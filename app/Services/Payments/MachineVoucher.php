<?php

namespace App\Services\Payments;

use App\Models\AuditLog;
use App\Models\CounterSale;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * El correlativo del voucher sale de la máquina: al registrar un cobro con
 * tarjeta sin número, se busca en Mercado Pago el cobro por ese monto que nadie
 * ha anotado todavía y se le pone su correlativo. Así recepción no tiene que
 * acordarse de cuál toca: el sistema le dice qué escribir en el papel.
 *
 * Nunca traba el cobro: si no se encuentra, hay dos posibles o Mercado Pago no
 * responde, el pago queda guardado y el voucher pendiente, con un aviso.
 */
class MachineVoucher
{
    private const LOOKBACK_HOURS = 12;

    private const AHEAD_MINUTES = 10;

    /** Con dos cobros del mismo monto sin anotar, solo se elige uno si es el único así de reciente. */
    private const RECENT_MINUTES = 20;

    public function __construct(private readonly MercadoPagoHistory $history, private readonly MercadoPagoClient $client) {}

    public function enabled(): bool
    {
        return $this->client->enabled();
    }

    /** @return array{ok: bool, text: string}|null Aviso para recepción; null si no corresponde numerar. */
    public function forPayment(Payment $payment, ?int $userId): ?array
    {
        if (! $this->enabled() || ! in_array($payment->paymentMethod?->code, ['debito', 'credito'], true)) {
            return null;
        }
        if (filled($payment->voucher_number)) {
            return $this->write($payment->voucher_number, (int) $payment->amount);
        }

        try {
            $at = $payment->created_at->copy();
            [$charge, $others] = $this->find((int) $payment->amount, $at, [$payment->id]);
            $group = collect([$payment]);

            // Un solo cobro de la máquina anotado en dos partes (alojamiento y consumo):
            // se junta con los pagos de la misma reserva que siguen sin número.
            if (! $charge && ! $others) {
                $siblings = Payment::where('booking_id', $payment->booking_id)->whereKeyNot($payment->id)
                    ->where('status', 'aprobado')->whereNull('voucher_number')
                    ->whereHas('paymentMethod', fn ($q) => $q->whereIn('code', ['debito', 'credito']))
                    ->where('created_at', '>=', $at->copy()->subHours(self::LOOKBACK_HOURS))->get();
                if ($siblings->isNotEmpty()) {
                    $group = $group->concat($siblings);
                    [$charge, $others] = $this->find((int) $group->sum('amount'), $at, $group->pluck('id')->all());
                }
            }

            if (! $charge) {
                return $this->pending((int) $payment->amount, $others);
            }
            $voucher = (string) (int) $charge['correlative'];
            foreach ($group as $p) {
                $p->update(['voucher_number' => $voucher]);
                AuditLog::record($userId, 'pago.voucher_automatico', 'Payment', $p->id, null,
                    ['voucher_number' => $voucher, 'operacion_mp' => $charge['id']]);
            }

            return $this->write($voucher, (int) $charge['amount'], $charge['at']);
        } catch (Throwable $e) {
            report($e);

            return $this->unavailable();
        }
    }

    /** @return array{ok: bool, text: string}|null */
    public function forCounterSale(CounterSale $sale, ?int $userId): ?array
    {
        if (! $this->enabled() || ! in_array($sale->paymentMethod?->code, ['debito', 'credito'], true)) {
            return null;
        }
        if (filled($sale->voucher_number)) {
            return $this->write($sale->voucher_number, (int) $sale->amount);
        }

        try {
            [$charge, $others] = $this->find((int) $sale->amount, $sale->paid_at->copy(), ['vs'.$sale->id]);
            if (! $charge) {
                return $this->pending((int) $sale->amount, $others);
            }
            $voucher = (string) (int) $charge['correlative'];
            $sale->update(['voucher_number' => $voucher]);
            AuditLog::record($userId, 'venta_suelta.voucher_automatico', 'CounterSale', $sale->id, null,
                ['voucher_number' => $voucher, 'operacion_mp' => $charge['id']]);

            return $this->write($voucher, (int) $charge['amount'], $charge['at']);
        } catch (Throwable $e) {
            report($e);

            return $this->unavailable();
        }
    }

    /**
     * @param  array<int, int|string>  $ignore  pagos que se están numerando
     * @return array{0: ?array, 1: array} el cobro elegido, o los posibles si no se puede elegir
     */
    private function find(int $amount, Carbon $at, array $ignore): array
    {
        $from = $at->copy()->subHours(self::LOOKBACK_HOURS);
        $to = $at->copy()->addMinutes(self::AHEAD_MINUTES);
        /** @var Collection<int, array> $free */
        $free = $this->history->machineCharges($from, $to, $ignore)
            ->filter(fn (array $r) => ! $r['in_system'] && $r['status'] === 'approved' && $r['correlative']
                && $r['amount'] === $amount && $r['at']->between($from, $to))
            ->sortBy(fn (array $r) => $r['at']->getTimestamp())->values();

        if ($free->count() === 1) {
            return [$free->first(), []];
        }
        $recent = $free->filter(fn (array $r) => abs($r['at']->diffInMinutes($at, false)) <= self::RECENT_MINUTES);

        return $recent->count() === 1 ? [$recent->first(), []] : [null, $free->all()];
    }

    private function money(int $amount): string
    {
        return '$'.number_format($amount, 0, ',', '.');
    }

    private function write(string $voucher, int $amount, ?Carbon $chargedAt = null): array
    {
        $number = VoucherNumber::number($voucher);
        $label = $number === null ? $voucher : 'V'.str_pad((string) $number, 2, '0', STR_PAD_LEFT);

        return ['ok' => true, 'text' => 'Escribe '.$label.' en el voucher de '.$this->money($amount)
            .($chargedAt ? ' (cobrado a las '.$chargedAt->format('H:i').')' : '').'.'];
    }

    private function pending(int $amount, array $options): array
    {
        if ($options) {
            $list = collect($options)->map(fn (array $r) => 'V'.$r['correlative'].' ('.$r['at']->format('H:i').')')->implode(' o ');

            return ['ok' => false, 'text' => 'Pago guardado SIN voucher: hay varios cobros de '.$this->money($amount).' sin anotar: '.$list.'. Mira la hora en el papel y anótalo en el pago.'];
        }

        return ['ok' => false, 'text' => 'Pago guardado SIN voucher: en la máquina no aparece un cobro de '.$this->money($amount).' sin anotar. Revisa que el monto sea el que cobraste y anota el número en el pago.'];
    }

    private function unavailable(): array
    {
        return ['ok' => false, 'text' => 'Pago guardado SIN voucher: Mercado Pago no respondió. Anota el número en el pago cuando puedas.'];
    }
}
