<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\CounterSale;
use App\Services\Analyst\HistoricalDataService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * «Extras por mes»: cómo va creciendo la venta de extras (consumos y extras core) mes a mes,
 * con lo de las planillas y, aparte, lo que ya vende el sistema. Solo cifras.
 */
class ExtrasByMonthController extends Controller
{
    private const TZ = 'America/Santiago';

    public function index(HistoricalDataService $historical): View
    {
        // Planillas y, después de su último mes, lo que vende el sistema: así la tabla sigue
        // sumando meses sola (antes se quedaba en octubre, 12-nov).
        $months = $historical->extrasByMonth();
        $lastPlanilla = $months->last()['month'] ?? null;
        $months = $months->concat($this->systemMonths()
            ->filter(fn (array $m) => $lastPlanilla === null || $m['month']->gt($lastPlanilla)))->values();

        // Cada mes frente al anterior: en pesos y por estadía. El mes en curso se compara con los
        // mismos días del mes anterior (1 al 29 contra 1 al 29), así no quedan columnas en blanco.
        $perStay = fn (array $m) => $m['stays'] ? (int) round($m['extras'] / $m['stays']) : 0;
        $change = fn (int $now, int $before) => $before > 0 ? (int) round(($now - $before) / $before * 100) : null;
        $rows = $months->map(function (array $m, int $i) use ($months, $perStay, $change, $historical) {
            $prev = $i > 0 ? $months[$i - 1] : null;
            $base = $prev;
            if ($prev && $m['partial']) {
                $from = $prev['month']->copy()->startOfMonth();
                $to = $from->copy()->day(min($m['last_day']->day, $from->daysInMonth));
                $base = ($prev['source'] ?? 'planilla') === 'sistema'
                    ? $this->systemBetween($from, $to)
                    : $historical->extrasBetween($from, $to);
                $base['to'] = $to;
            }
            $all = $m['extras'] + $m['core'];

            return $m + [
                'all' => $all,
                'per_stay' => $perStay($m),
                'per_day' => $m['days'] ? (int) round($m['extras'] / $m['days']) : 0,
                'share' => $m['total'] ? round($m['extras'] / $m['total'] * 100, 1) : 0.0,
                'core_share' => $m['total'] ? round($m['core'] / $m['total'] * 100, 1) : 0.0,
                'core_per_stay' => $m['stays'] ? (int) round($m['core'] / $m['stays']) : 0,
                'change_extras' => $base ? $change($m['extras'], $base['extras']) : null,
                'change_per_stay' => $base ? $change($perStay($m), $perStay($base)) : null,
                'change_core' => $base ? $change($m['core'], $base['core']) : null,
                'change_all' => $base ? $change($all, $base['extras'] + $base['core']) : null,
                'compared_to' => $m['partial'] && $base ? $base['to'] : null,
                'base_all' => $base ? $base['extras'] + $base['core'] : null,
                'all_per_stay' => $m['stays'] ? (int) round($all / $m['stays']) : 0,
            ];
        });

        return view('admin.analytics.extras', [
            'rows' => $rows,
            'system' => $this->system()->filter(fn (array $m) => $lastPlanilla !== null && $m['month'] <= $lastPlanilla->format('Y-m'))->values(),
        ]);
    }

    /**
     * Meses del sistema con la misma forma que los de la planilla: estadías pagadas completas,
     * extras (consumos, también los escritos a mano y la venta suelta) y extras core (hora
     * extra, extensiones, lavandería y persona adicional, que el sistema cobra dentro del
     * precio de la estadía). Subir de categoría y las diferencias de tarifa van con el alojamiento.
     */
    private function systemMonths(): Collection
    {
        $today = now(self::TZ);
        $monthOf = fn ($at) => $at->copy()->timezone(self::TZ)->format('Y-m');

        $counter = $this->counterSales()->groupBy(fn (CounterSale $s) => $monthOf($s->paid_at))->map(fn (Collection $g) => (int) $g->sum('amount'));

        return $this->paidBookings()
            ->filter(fn (Booking $b) => $b->starts_at->lte(now()))
            ->groupBy(fn (Booking $b) => $monthOf($b->starts_at))
            ->sortKeys()
            ->map(function (Collection $g, string $ym) use ($today, $counter) {
                $first = Carbon::parse($ym.'-01', self::TZ);
                $lastDay = Carbon::parse($g->max(fn (Booking $b) => $b->starts_at->copy()->timezone(self::TZ)->toDateString()));

                return ['month' => $first]
                    + $this->summarize($g, (int) $counter->get($ym, 0))
                    + [
                        'days' => $g->map(fn (Booking $b) => $b->starts_at->copy()->timezone(self::TZ)->toDateString())->unique()->count(),
                        'partial' => $first->isSameMonth($today),
                        'last_day' => $lastDay,
                        'source' => 'sistema',
                    ];
            })->values();
    }

    /** Lo del sistema entre dos días (inclusive), para comparar el mes en curso con los mismos días del anterior. */
    private function systemBetween(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->timezone(self::TZ)->startOfDay();
        $end = $to->copy()->timezone(self::TZ)->endOfDay();
        $counter = (int) $this->counterSales()->filter(fn (CounterSale $s) => $s->paid_at->between($start, $end))->sum('amount');

        return $this->summarize($this->paidBookings()->filter(fn (Booking $b) => $b->starts_at->between($start, $end)), $counter);
    }

    /** @return array{stays: int, lodging: int, extras: int, core: int, total: int} */
    private function summarize(Collection $bookings, int $counter): array
    {
        $lodging = $extras = $core = $damages = 0;
        foreach ($bookings as $b) {
            $paid = $b->paidAddons();
            $extraGuests = min((int) $b->extra_guests_fee, (int) $b->price_final);
            $lodging += (int) $b->price_final - $extraGuests + (int) $paid->filter(fn ($a) => $a->isLodgingAdjustment())->sum('amount');
            $extras += (int) $paid->filter(fn ($a) => $a->isConsumo())->sum('amount');
            $damages += (int) $paid->filter(fn ($a) => $a->isDamageCharge())->sum('amount');
            $core += $extraGuests + (int) $paid->filter(fn ($a) => $a->isCoreExtra() && ! $a->isLodgingAdjustment() && ! $a->isDamageCharge())->sum('amount');
        }
        $extras += $counter;

        return ['stays' => $bookings->count(), 'lodging' => $lodging, 'extras' => $extras, 'core' => $core, 'damages' => $damages, 'total' => $lodging + $extras + $core];
    }

    private ?Collection $paidBookings = null;

    private function paidBookings(): Collection
    {
        return $this->paidBookings ??= Booking::with(['addons', 'payments'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale())
            ->values();
    }

    private function counterSales(): Collection
    {
        return CounterSale::tableReady()
            ? CounterSale::valid()->whereNotNull('paid_at')->get(['paid_at', 'amount'])
            : collect();
    }

    /** Lo que vende el sistema por mes (reservas con su pago completo), aparte de las planillas. */
    private function system(): Collection
    {
        return $this->paidBookings()
            ->groupBy(fn (Booking $b) => $b->starts_at->copy()->timezone(self::TZ)->format('Y-m'))
            ->map(fn (Collection $rows, string $ym) => [
                'month' => $ym,
                'stays' => $rows->count(),
                'extras' => (int) $rows->sum(fn (Booking $b) => $b->paidAddons()->filter(fn ($a) => $a->isConsumo())->sum('amount')),
            ])
            ->filter(fn (array $m) => $m['extras'] > 0 || $m['stays'] > 0)
            ->sortKeys()->values();
    }
}
