<?php

namespace App\Services\Credits;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\StoreCredit;
use App\Models\StoreCreditUse;
use App\Services\Booking\PaymentService;
use App\Services\Payments\MachineChargeGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saldo a favor. Crear el código no mueve dinero: el pago sigue en la reserva
 * cancelada. Usarlo TRASLADA ese pago (o la parte que se usa) a la reserva
 * nueva, conservando medio, N° de operación y fecha de cobro. Así el dinero se
 * cuenta una sola vez en caja, ventas, turno y cuadre con Mercado Pago.
 */
class StoreCreditService
{
    public function __construct(private PaymentService $paymentService) {}

    public function issue(Booking $booking, ?int $userId): StoreCredit
    {
        return DB::transaction(function () use ($booking, $userId) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $fail = fn (string $msg) => throw ValidationException::withMessages(['saldo_favor' => $msg]);

            if ($booking->booking_status !== 'CANCELADA') {
                $fail('Solo una reserva cancelada puede dejar saldo a favor.');
            }
            if ($booking->checked_in_at) {
                $fail('Esta reserva tuvo check-in: no puede dejar saldo a favor.');
            }
            if (StoreCredit::where('source_booking_id', $booking->id)->where('status', 'activo')->exists()) {
                $fail('Esta reserva ya tiene un código de saldo a favor.');
            }
            $paid = $booking->paidAmount();
            if ($paid <= 0) {
                $fail('Esta reserva no tiene pagos vigentes: no hay saldo que dejar a favor.');
            }

            $credit = StoreCredit::create([
                'code' => StoreCredit::generateCode(),
                'customer_id' => $booking->customer_id,
                'source_booking_id' => $booking->id,
                'amount' => $paid,
                'balance' => $paid,
                'expires_at' => now()->addDays(StoreCredit::VALID_DAYS)->endOfDay(),
                'status' => 'activo',
                'created_by' => $userId,
            ]);
            $booking->update(['notes' => trim(($booking->notes ? $booking->notes."\n" : '').'Saldo a favor: código '.$credit->code.' por $'.number_format($paid, 0, ',', '.').'.')]);
            AuditLog::record($userId, 'saldo_favor.crear', 'StoreCredit', $credit->id, null, $credit->only(['code', 'source_booking_id', 'amount', 'expires_at']));

            return $credit;
        }, 3);
    }

    /** Valida el código sin usarlo; devuelve el saldo o lanza el motivo. */
    public function usable(?string $code): StoreCredit
    {
        $credit = StoreCredit::findByCode($code);
        if (! $credit) {
            throw ValidationException::withMessages(['saldo_favor' => 'Ese código de saldo a favor no existe. Revisa que esté bien escrito.']);
        }
        if ($reason = $credit->unusableReason()) {
            throw ValidationException::withMessages(['saldo_favor' => $reason]);
        }

        return $credit;
    }

    /**
     * Usa el código en una reserva: traslada hasta lo que le falta pagar. Lo que
     * sobra queda en el código (y en la reserva cancelada) hasta que venza.
     */
    public function apply(string $code, Booking $target, string $channel, ?int $userId): StoreCreditUse
    {
        return DB::transaction(function () use ($code, $target, $channel, $userId) {
            $credit = $this->usable($code);
            $credit = StoreCredit::whereKey($credit->id)->lockForUpdate()->firstOrFail();
            $fail = fn (string $msg) => throw ValidationException::withMessages(['saldo_favor' => $msg]);
            if ($reason = $credit->unusableReason()) {
                $fail($reason);
            }

            $target = Booking::whereKey($target->id)->lockForUpdate()->firstOrFail();
            if ((int) $target->id === (int) $credit->source_booking_id) {
                $fail('El código no se puede usar en la misma reserva que lo generó.');
            }
            if (! in_array($target->booking_status, ['PENDIENTE_PAGO', 'RETENIDA', 'BORRADOR', 'CONFIRMADA', 'EN_CURSO'], true)) {
                $fail('Esta reserva está cerrada: el saldo a favor solo se usa en una reserva vigente.');
            }
            $source = Booking::whereKey($credit->source_booking_id)->lockForUpdate()->firstOrFail();
            $due = $target->balanceDue();
            if ($due <= 0) {
                $fail('Esta reserva no tiene nada pendiente de pago.');
            }
            $amount = min($credit->balance, $due, $source->paidAmount());
            if ($amount <= 0) {
                $fail('El pago que respaldaba este código ya no está (¿se devolvió?). Revisa la reserva '.$source->code.'.');
            }

            $use = StoreCreditUse::create([
                'store_credit_id' => $credit->id, 'booking_id' => $target->id,
                'amount' => $amount, 'channel' => $channel, 'used_by' => $userId,
            ]);
            $this->movePayments($source, $target, $amount, $credit, $use);
            $credit->update(['balance' => $credit->balance - $amount]);

            $note = 'Saldo a favor '.$credit->code.': $'.number_format($amount, 0, ',', '.');
            $target->update(['notes' => trim(($target->notes ? $target->notes."\n" : '').$note.' traído de '.$source->code.'.')]);
            $source->update(['notes' => trim(($source->notes ? $source->notes."\n" : '').$note.' usado en '.$target->code.'.')]);

            $this->paymentService->recalculateStatus($target->fresh());
            $this->paymentService->recalculateStatus($source->fresh());
            MachineChargeGuard::forget();

            AuditLog::record($userId, 'saldo_favor.usar', 'StoreCredit', $credit->id, ['balance' => $credit->balance + $amount],
                ['balance' => $credit->balance, 'reserva' => $target->code, 'monto' => $amount, 'canal' => $channel]);

            return $use;
        }, 3);
    }

    public function void(StoreCredit $credit, string $reason, ?int $userId): void
    {
        DB::transaction(function () use ($credit, $reason, $userId) {
            $credit = StoreCredit::whereKey($credit->id)->lockForUpdate()->firstOrFail();
            if ($credit->status !== 'activo') {
                throw ValidationException::withMessages(['saldo_favor' => 'Ese código ya estaba anulado.']);
            }
            $credit->update(['status' => 'anulado', 'voided_by' => $userId, 'void_reason' => $reason]);
            AuditLog::record($userId, 'saldo_favor.anular', 'StoreCredit', $credit->id, ['status' => 'activo'], ['status' => 'anulado', 'motivo' => $reason, 'saldo' => $credit->balance]);
        }, 3);
    }

    /**
     * Traslada $amount de los pagos aprobados de la reserva origen a la nueva.
     * Un pago que cabe entero se cambia de reserva; uno que sobra se divide en
     * dos con el mismo medio, documentos y fecha (el trasladado lleva "-SF{n}"
     * en su referencia, igual que "-G" en cotizaciones y "-RESTO-" en devoluciones).
     */
    private function movePayments(Booking $source, Booking $target, int $amount, StoreCredit $credit, StoreCreditUse $use): void
    {
        $remaining = $amount;
        $payments = Payment::where('booking_id', $source->id)->where('status', 'aprobado')->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();
        $tag = 'Saldo a favor '.$credit->code.' (de '.$source->code.').';

        Payment::withoutEvents(function () use ($payments, &$remaining, $target, $tag, $use) {
            foreach ($payments as $payment) {
                if ($remaining <= 0) {
                    break;
                }
                if ($payment->amount <= $remaining) {
                    $payment->update(['booking_id' => $target->id, 'notes' => trim($tag.' '.(string) $payment->notes)]);
                    $remaining -= $payment->amount;

                    continue;
                }

                $payment->update(['amount' => $payment->amount - $remaining]);
                $moved = new Payment([
                    'booking_id' => $target->id,
                    'payment_method_id' => $payment->payment_method_id,
                    'amount' => $remaining,
                    'status' => 'aprobado',
                    'external_id' => $payment->external_id ? $payment->external_id.'-SF'.$use->id : null,
                    'voucher_number' => $payment->voucher_number,
                    'receipt_number' => $payment->receipt_number,
                    'raw_payload' => $payment->raw_payload,
                    'registered_by' => $payment->registered_by,
                    'notes' => trim($tag.' Parte del pago #'.$payment->id.'.'),
                ]);
                $moved->forceFill(['created_at' => $payment->created_at])->save();
                $remaining = 0;
            }
        });
    }
}
