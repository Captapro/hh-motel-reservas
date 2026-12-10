<?php

namespace App\Services\Payments;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\CounterSale;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Quote;
use App\Models\Refund;
use App\Services\Booking\PaymentService;
use App\Services\Integrations\GhlReservationNotifier;
use App\Services\Sales\CounterSaleService;
use Illuminate\Support\Carbon;
use App\Support\PaymentAlerts;
use App\Support\Rut;
use Illuminate\Support\Facades\DB;

/**
 * Traduce un pago de Mercado Pago a nuestro registro de pagos. Es seguro
 * llamarlo muchas veces con el mismo pago: la referencia "MP-{id}" es única.
 */
class MercadoPagoPayments
{
    public function __construct(private PaymentService $payments) {}

    /** @param array<string, mixed> $mp respuesta de GET /v1/payments/{id} */
    public function record(array $mp): string
    {
        $mpId = (string) ($mp['id'] ?? '');
        $code = (string) ($mp['external_reference'] ?? '');
        $status = (string) ($mp['status'] ?? '');
        if (str_starts_with($code, 'COT-')) {
            return $this->recordQuote($mp, $mpId, $status, $code);
        }
        $booking = $code !== '' ? Booking::where('code', $code)->first() : null;

        if ($mpId === '' || ! $booking) {
            return 'ignorado';
        }

        $externalId = 'MP-'.$mpId;
        $existing = Payment::where('external_id', $externalId)->first();

        // Devuelto o contracargado desde el panel de Mercado Pago. Si antes
        // hubo una devolución parcial, lo que quedaba vive en "MP-{id}-RESTO-…".
        if (in_array($status, ['refunded', 'charged_back'], true)) {
            if (! $existing) {
                return 'ignorado';
            }
            $result = $this->markRefunded($existing, 'Devuelto desde Mercado Pago ('.$status.')');
            // Lo trasladado con un código de saldo a favor vive en "MP-{id}-SF{n}" (en otra reserva).
            Payment::where(fn ($q) => $q->where('external_id', 'like', $externalId.'-RESTO-%')->orWhere('external_id', 'like', $externalId.'-SF%'))
                ->where('status', 'aprobado')->get()
                ->each(fn (Payment $rest) => $this->markRefunded($rest, 'Devuelto desde Mercado Pago ('.$status.')'));

            return $result;
        }

        if ($status !== 'approved' || $existing) {
            return $existing ? 'ya_registrado' : 'ignorado';
        }

        return DB::transaction(function () use ($booking, $mp, $externalId) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->first();
            $amount = (int) round((float) ($mp['transaction_amount'] ?? 0));
            $wasClosed = in_array($locked->booking_status, ['CANCELADA', 'EXPIRADA', 'NO_SHOW'], true);
            $overpaid = $amount > $locked->balanceDue();

            $method = PaymentMethod::firstOrCreate(
                ['code' => 'mercado_pago'],
                ['name' => 'Mercado Pago', 'requires_external_id' => true, 'is_active' => true],
            );

            // El dinero ya entró: se registra siempre, aunque la reserva ya no esté vigente.
            $payment = Payment::create([
                'booking_id' => $locked->id,
                'payment_method_id' => $method->id,
                'amount' => $amount,
                'status' => 'aprobado',
                'external_id' => $externalId,
                'raw_payload' => ['id' => $mp['id'] ?? null, 'status' => $mp['status'] ?? null, 'payment_type_id' => $mp['payment_type_id'] ?? null, 'date_approved' => $mp['date_approved'] ?? null],
                'notes' => 'Pago en línea (Mercado Pago)',
            ]);
            $this->fillCustomerRut($locked, $mp);
            $statusBefore = (string) $locked->booking_status;
            $this->payments->recalculateStatus($locked->fresh());
            DB::afterCommit(fn () => app(GhlReservationNotifier::class)->paymentRegistered($locked->fresh(), $payment, $statusBefore));

            if ($wasClosed || $overpaid) {
                $aviso = $wasClosed
                    ? '⚠ Pago de Mercado Pago recibido con la reserva '.strtolower($locked->booking_status).': revisa si corresponde reactivarla o devolver el dinero.'
                    : '⚠ Pago de Mercado Pago por más que el saldo: revisa si corresponde devolver la diferencia.';
                $locked->update(['notes' => trim(($locked->notes ? $locked->notes."\n" : '').$aviso)]);
            }

            PaymentAlerts::record($payment->id, $locked->code, $amount, $wasClosed || $overpaid);
            AuditLog::record(null, 'pago.mercadopago', 'Payment', $payment->id, null, $payment->only(['booking_id', 'amount', 'external_id']) + ['revisar' => $wasClosed || $overpaid]);

            return $wasClosed || $overpaid ? 'registrado_revisar' : 'registrado';
        });
    }

    /**
     * Un cobro que paga una cotización: se reparte entre sus reservas, un pago
     * por cada una ("MP-{id}" y "MP-{id}-G2", "-G3"…), para que caja, ventas y
     * el cruce con Mercado Pago sigan sumando por reserva.
     */
    private function recordQuote(array $mp, string $mpId, string $status, string $code): string
    {
        $quote = Quote::where('code', $code)->first();
        if ($mpId === '' || ! $quote) {
            return 'ignorado';
        }
        $externalId = 'MP-'.$mpId;
        $group = fn () => Payment::where('external_id', $externalId)->orWhere('external_id', 'like', $externalId.'-%');

        if ($quote->load('bookings')->isEventOnly()) {
            return $this->recordEvent($mp, $mpId, $status, $quote);
        }

        if (in_array($status, ['refunded', 'charged_back'], true)) {
            $paid = $group()->where('status', 'aprobado')->get();
            $paid->each(fn (Payment $p) => $this->markRefunded($p, 'Devuelto desde Mercado Pago ('.$status.')'));

            return $paid->isEmpty() ? 'ignorado' : 'devuelto';
        }
        if ($status !== 'approved') {
            return 'ignorado';
        }

        return DB::transaction(function () use ($quote, $mp, $externalId, $group) {
            $bookings = Booking::where('quote_id', $quote->id)->orderBy('id')->lockForUpdate()->get();
            if ($group()->exists()) {
                return 'ya_registrado';
            }
            if ($bookings->isEmpty()) {
                return 'ignorado';
            }
            $amount = (int) round((float) ($mp['transaction_amount'] ?? 0));
            $closed = fn (Booking $b) => in_array($b->booking_status, ['CANCELADA', 'EXPIRADA', 'NO_SHOW'], true);

            // Cada reserva recibe lo que debe; si sobra (o están anuladas), el resto queda en la primera.
            $shares = [];
            $left = $amount;
            foreach ($bookings->reject($closed) as $booking) {
                $share = min($left, $booking->balanceDue());
                if ($share > 0) {
                    $shares[$booking->id] = $share;
                    $left -= $share;
                }
            }
            if ($left > 0) {
                $first = array_key_first($shares) ?? $bookings->first()->id;
                $shares[$first] = ($shares[$first] ?? 0) + $left;
            }
            $review = $left > 0 || $bookings->contains($closed);

            $method = PaymentMethod::firstOrCreate(
                ['code' => 'mercado_pago'],
                ['name' => 'Mercado Pago', 'requires_external_id' => true, 'is_active' => true],
            );

            $n = 0;
            foreach ($bookings->whereIn('id', array_keys($shares)) as $booking) {
                $n++;
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'payment_method_id' => $method->id,
                    'amount' => $shares[$booking->id],
                    'status' => 'aprobado',
                    'external_id' => $n === 1 ? $externalId : $externalId.'-G'.$n,
                    'raw_payload' => ['id' => $mp['id'] ?? null, 'status' => $mp['status'] ?? null, 'payment_type_id' => $mp['payment_type_id'] ?? null, 'date_approved' => $mp['date_approved'] ?? null],
                    'notes' => 'Pago en línea (Mercado Pago) · cotización '.$quote->code.' por $'.number_format($amount, 0, ',', '.'),
                ]);
                $statusBefore = (string) $booking->booking_status;
                $this->payments->recalculateStatus($booking->fresh());
                if ($review) {
                    $booking->refresh()->update(['notes' => trim($booking->notes."\n".'⚠ Pago de la cotización '.$quote->code.' recibido con reservas anuladas, vencidas o por más que el saldo: revisa antes de confirmar o devolver.')]);
                }
                // Un solo aviso al cliente y una sola alerta, no una por Playroom.
                if ($n === 1) {
                    $this->fillCustomerRut($booking, $mp);
                    // Se envía al final, cuando ya están todas confirmadas.
                    DB::afterCommit(fn () => app(GhlReservationNotifier::class)->paymentRegistered($booking->fresh(), $payment, $statusBefore));
                    PaymentAlerts::record($payment->id, $booking->code, $amount, $review);
                }
                AuditLog::record(null, 'pago.mercadopago', 'Payment', $payment->id, null, $payment->only(['booking_id', 'amount', 'external_id']) + ['cotizacion' => $quote->code, 'revisar' => $review]);
            }

            return $review ? 'registrado_revisar' : 'registrado';
        });
    }

    /**
     * Cotización de evento o espacio (sin Playrooms): el cobro en línea queda
     * como venta suelta, así aparece en caja, ventas y panel del contador.
     */
    private function recordEvent(array $mp, string $mpId, string $status, Quote $quote): string
    {
        return DB::transaction(function () use ($mp, $mpId, $status, $quote) {
            $quote = Quote::with('bookings', 'customer')->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if (in_array($status, ['refunded', 'charged_back'], true)) {
                $sale = $quote->counterSale;
                if (! $sale || $sale->isVoided()) {
                    return 'ignorado';
                }
                app(CounterSaleService::class)->void($sale, 'Devuelto desde Mercado Pago ('.$status.')', null);

                return 'devuelto';
            }
            if ($status !== 'approved') {
                return 'ignorado';
            }
            if ($quote->counter_sale_id) {
                return 'ya_registrado';
            }
            $amount = (int) round((float) ($mp['transaction_amount'] ?? 0));
            $method = PaymentMethod::firstOrCreate(
                ['code' => 'mercado_pago'],
                ['name' => 'Mercado Pago', 'requires_external_id' => true, 'is_active' => true],
            );
            $hash = md5('MP-'.$mpId);
            $sale = CounterSale::create([
                'request_token' => substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-'.substr($hash, 12, 4).'-'.substr($hash, 16, 4).'-'.substr($hash, 20),
                'status' => CounterSale::VIGENTE,
                'buyer_name' => mb_substr($quote->customer->name, 0, 120),
                'notes' => 'Cotización '.$quote->code.' · Mercado Pago '.$mpId,
                'total' => $quote->linesTotal(),
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'paid_at' => isset($mp['date_approved']) ? Carbon::parse($mp['date_approved'])->setTimezone(config('app.timezone')) : now(),
            ]);
            foreach ($quote->lines() as $line) {
                $sale->items()->create([
                    'description' => mb_substr($quote->code.' · '.($line['quantity'] > 1 ? $line['quantity'].' x ' : '').$line['description'], 0, 255),
                    'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'amount' => $line['amount'],
                ]);
            }
            $review = $quote->annulled_at !== null || $quote->expires_at->isPast() || $amount !== $quote->linesTotal();
            $quote->update(['counter_sale_id' => $sale->id]);
            PaymentAlerts::record(-$sale->id, $quote->code, $amount, $review);
            AuditLog::record(null, 'pago.mercadopago', 'Quote', $quote->id, null, ['cotizacion' => $quote->code, 'monto' => $amount, 'venta_suelta' => $sale->id, 'revisar' => $review]);
            DB::afterCommit(fn () => app(GhlReservationNotifier::class)->eventPaid($quote->fresh(['customer', 'bookings']), $amount));

            return $review ? 'registrado_revisar' : 'registrado';
        });
    }

    /**
     * El RUT que el cliente escribió al pagar en Mercado Pago completa su ficha,
     * solo si todavía no tiene documento y el RUT es válido: nunca pisa uno ya cargado.
     */
    private function fillCustomerRut(Booking $booking, array $mp): void
    {
        $customer = $booking->customer;
        if (! $customer || $customer->documentNumber()) {
            return;
        }

        $id = $mp['payer']['identification'] ?? $mp['card']['cardholder']['identification'] ?? null;
        $number = is_array($id) && strtoupper((string) ($id['type'] ?? '')) === 'RUT' ? (string) ($id['number'] ?? '') : '';
        if ($number === '' || ! Rut::isValid($number)) {
            return;
        }

        $customer->update(['rut' => Rut::normalize($number), 'document_type' => 'rut']);
        AuditLog::record(null, 'cliente.rut_mercadopago', 'Customer', $customer->id, null, ['reserva' => $booking->code]);
    }

    /**
     * Devolución de una parte de un pago: el pago original queda como
     * reembolsado y se crea otro aprobado por lo que el cliente sigue
     * pagando, con el mismo medio, documentos y fecha del original. Así la
     * caja, las ventas y los reportes siguen sumando solo pagos aprobados.
     */
    public function markPartiallyRefunded(Payment $payment, int $refundAmount, string $reason, ?int $userId = null): Payment
    {
        return DB::transaction(function () use ($payment, $refundAmount, $reason, $userId) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->status !== 'aprobado' || $refundAmount <= 0 || $refundAmount >= $locked->amount) {
                throw new \InvalidArgumentException('Monto de devolución parcial inválido.');
            }

            $locked->update(['status' => 'reembolsado']);
            $refund = Refund::create(['payment_id' => $locked->id, 'amount' => $refundAmount, 'reason' => $reason, 'status' => 'procesado', 'processed_by' => $userId]);

            $base = preg_replace('/-RESTO-\d+$/', '', (string) $locked->external_id);
            $rest = Payment::create([
                'booking_id' => $locked->booking_id,
                'payment_method_id' => $locked->payment_method_id,
                'amount' => $locked->amount - $refundAmount,
                'status' => 'aprobado',
                'external_id' => $locked->external_id ? $base.'-RESTO-'.$refund->id : null,
                'voucher_number' => $locked->voucher_number,
                'receipt_number' => $locked->receipt_number,
                'raw_payload' => $locked->raw_payload,
                'registered_by' => $locked->registered_by,
                'notes' => trim('Resto tras devolver $'.number_format($refundAmount, 0, ',', '.').' del pago #'.$locked->id.'. '.(string) $locked->notes),
            ]);
            // Misma fecha que el original: la plata que se queda entró ese día.
            $rest->forceFill(['created_at' => $locked->created_at])->saveQuietly();

            $this->payments->recalculateStatus($locked->booking()->first());
            AuditLog::record($userId, 'pago.devolver_parcial', 'Payment', $locked->id, ['status' => 'aprobado', 'amount' => $locked->amount], ['status' => 'reembolsado', 'devuelto' => $refundAmount, 'pago_resto' => $rest->id, 'motivo' => $reason]);

            return $rest;
        });
    }

    /** Marca un pago como devuelto y deja el registro de la devolución. */
    public function markRefunded(Payment $payment, string $reason, ?int $userId = null): string
    {
        if ($payment->status !== 'aprobado') {
            return 'ya_registrado';
        }

        DB::transaction(function () use ($payment, $reason, $userId) {
            $payment->update(['status' => 'reembolsado']);
            Refund::create(['payment_id' => $payment->id, 'amount' => $payment->amount, 'reason' => $reason, 'status' => 'procesado', 'processed_by' => $userId]);
            $this->payments->recalculateStatus($payment->booking()->first());
            AuditLog::record($userId, 'pago.devolver', 'Payment', $payment->id, ['status' => 'aprobado'], ['status' => 'reembolsado', 'motivo' => $reason]);
        });

        return 'devuelto';
    }
}
