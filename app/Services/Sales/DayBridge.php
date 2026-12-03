<?php

namespace App\Services\Sales;

use App\Models\Booking;
use App\Models\CounterSale;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * "Cómo cuadra el día": el puente entre la venta (por día de uso) y lo cobrado
 * (por día de pago), reserva por reserva.
 *
 *   venta + cobrado hoy que no es venta de hoy − venta de hoy cobrada otro día
 *         + pagado de más = cobrado hoy
 *
 * Las definiciones son las mismas de Ventas y del panel del contador, para que
 * los dos extremos sean los números que ya se ven en esas pantallas.
 */
class DayBridge
{
    private const TZ = 'America/Santiago';

    /** @return array{sold:int, stays:int, counter:int, plus:Collection, minus:Collection, extra:Collection, collected:int, byMethod:Collection} */
    public function for(Carbon $date): array
    {
        $day = Carbon::createFromFormat('Y-m-d', $date->format('Y-m-d'), self::TZ)->startOfDay();
        $end = $day->copy()->endOfDay();
        $key = $day->toDateString();

        $stays = Booking::with(['customer', 'payments.paymentMethod', 'addons'])
            ->whereBetween('starts_at', [$day->copy(), $end])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale())
            ->keyBy('id');
        $payments = Payment::with(['paymentMethod', 'booking.customer'])
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$day->copy(), $end])
            ->orderBy('created_at')
            ->get();
        $counter = CounterSale::paidBetween($day->copy(), $end, ['paymentMethod']);

        $local = fn (Carbon $at) => $at->copy()->timezone(self::TZ);
        $line = fn (?Booking $b, string $why, int $amount) => [
            'code' => $b?->code, 'customer' => $b?->customer?->name, 'why' => $why, 'amount' => $amount,
        ];

        // Entró plata hoy, pero no es venta de hoy.
        // Un cobro corregido a $0 no cuenta: si no, su hora salía en la explicación.
        $plus = $payments->reject(fn (Payment $p) => (int) $p->amount === 0 || $stays->has($p->booking_id))
            ->groupBy('booking_id')
            ->map(function (Collection $group) use ($line, $local, $key) {
                $b = $group->first()->booking;
                $start = $b ? $local($b->starts_at) : null;
                $why = match (true) {
                    ! $b => 'cobro sin reserva',
                    in_array($b->booking_status, ['CANCELADA', 'EXPIRADA'], true) => 'reserva anulada o vencida, era para el '.$start->format('d/m'),
                    $start->toDateString() > $key => 'pagó hoy, entra el '.$start->format('d/m'),
                    $this->pastMidnight($local($group->first()->created_at), $start) => 'cobrado pasada la medianoche ('.$local($group->first()->created_at)->format('H:i').'), de la estadía del '.$start->format('d/m'),
                    $start->toDateString() < $key => 'saldo de una estadía del '.$start->format('d/m'),
                    default => 'abono de hoy, aún sin pagar completa',
                };

                return $line($b, $why, (int) $group->sum('amount'));
            });

        // Venta de hoy cuya plata entró otro día, y plata de más que no suma a la venta.
        $minus = collect();
        $extra = collect();
        foreach ($stays as $b) {
            $approved = $b->payments->where('status', 'aprobado');
            $other = $approved->reject(fn (Payment $p) => (int) $p->amount === 0 || $local($p->created_at)->toDateString() === $key);
            if ((int) $other->sum('amount') !== 0) {
                $dates = $other->map(fn (Payment $p) => $local($p->created_at))->sort()->values();
                $start = $local($b->starts_at);
                $why = match (true) {
                    $dates->every(fn (Carbon $at) => $this->pastMidnight($at, $start)) => 'cobrado pasada la medianoche, el '.$dates->first()->format('d/m \\a \\l\\a\\s H:i'),
                    $dates->first()->toDateString() < $key => 'pagado antes, el '.$dates->map->format('d/m')->unique()->implode(' y '),
                    default => 'cobrado después, el '.$dates->map->format('d/m')->unique()->implode(' y '),
                };
                $minus->push($line($b, $why, (int) $other->sum('amount')));
            }
            $over = (int) $approved->sum('amount') - (int) $b->price_final - (int) $b->paidAddonsAmount();
            if ($over !== 0) {
                $extra->push($line($b, 'pagado que no suma a la venta (sobrepago o abono a un consumo)', $over));
            }
        }

        $labels = ['Máquina' => ['debito', 'credito'], 'Online' => ['mercado_pago'], 'Efectivo' => ['efectivo'], 'Transferencia' => ['transferencia']];
        $money = $payments->concat($counter);
        $byMethod = collect($labels)->map(fn (array $codes) => (int) $money->filter(fn ($p) => in_array($p->paymentMethod?->code, $codes, true))->sum('amount'));
        $rest = (int) $money->sum('amount') - (int) $byMethod->sum();
        if ($rest !== 0) {
            $byMethod['Otro'] = $rest;
        }

        return [
            'sold' => (int) $stays->sum(fn (Booking $b) => $b->price_final + $b->paidAddonsAmount()) + (int) $counter->sum('amount'),
            'stays' => $stays->count(),
            'counter' => $counter->count(),
            'plus' => $plus->filter(fn ($l) => $l['amount'] !== 0)->values(),
            'minus' => $minus,
            'extra' => $extra,
            'collected' => (int) $money->sum('amount'),
            // Máquina, online y efectivo van siempre, aunque estén en $0: así se ve que no hubo, no que falta.
            'byMethod' => $byMethod->filter(fn (int $total, string $label) => $total !== 0 || in_array($label, ['Máquina', 'Online', 'Efectivo'], true)),
        ];
    }

    /** Cobro hecho en la madrugada que sigue al día de la estadía: el caso típico de quien entra tarde en la noche. */
    private function pastMidnight(Carbon $paidAt, Carbon $stayStart): bool
    {
        return $paidAt->toDateString() === $stayStart->copy()->addDay()->toDateString() && $paidAt->hour < 8;
    }
}
