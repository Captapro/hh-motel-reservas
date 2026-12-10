<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\CustomerSegmentRule;
use App\Models\HistoricalSale;
use App\Models\PaymentMethod;
use App\Models\RoomCategory;
use App\Models\UpsellImpression;
use App\Models\UpsellOffer;
use App\Services\Analyst\HistoricalDataService;
use App\Services\Customers\UnifiedCustomerData;
use App\Services\Historical\HistoricalCustomerAnalysis;
use App\Services\Marketing\Attribution;
use App\Support\Rut;
use App\Support\SalesProjection;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    /** Segmentos y clientes que repiten: cálculos pesados que se guardan este tiempo. */
    private const SLOW_BLOCK_SECONDS = 600;

    /**
     * Todo el dashboard responde a UNA barra de filtros: rango de fechas
     * (preset o desde/hasta), métrica (reservas o venta) y categoría. Cada
     * corte se compara además contra el período inmediatamente anterior del
     * mismo largo. Cálculo en PHP sobre starts_at en hora de Santiago.
     */
    public function index(Request $request): View
    {
        [$start, $end, $preset] = $this->resolveRange($request);
        // Siempre en venta ($): la cantidad de reservas ya se ve en las tarjetas de arriba.
        $metric = 'revenue';
        $categoryId = (int) $request->query('category', 0) ?: null;

        [$prevStart, $prevEnd] = $this->previousRange($start, $end, $preset);

        $all = Booking::with(['room.category', 'addons.product', 'addons.combo', 'payments.paymentMethod', 'adOrigin', 'trackingData'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->when($categoryId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_category_id', $categoryId)))
            ->whereBetween('starts_at', [$prevStart->copy(), $end->copy()])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale());

        $current = $all->filter(fn (Booking $b) => $this->inRange($b, $start, $end))->values();
        $previous = $all->filter(fn (Booking $b) => $this->inRange($b, $prevStart, $prevEnd))->values();

        $val = fn (Booking $b) => $metric === 'revenue' ? $b->price_final + $b->paidAddonsAmount() : 1;
        $sum = fn (Collection $c) => (int) $c->sum($val);

        $weekdayNames = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

        // Fechas anteriores al sistema: las tarjetas y los días salen de la planilla de
        // recepción (antes «Mes pasado» daba todo en $0, 12-nov). Sin filtro de categoría,
        // porque la planilla no trae las categorías de hoy.
        $planCur = $categoryId ? null : $this->planilla($start, $end);
        $planPrev = $categoryId ? null : $this->planilla($prevStart, $prevEnd);

        $byWeekday = $this->overlay($current, $previous, fn (Booking $b) => $weekdayNames[$b->starts_at->timezone('America/Santiago')->dayOfWeekIso - 1], $val, $weekdayNames)
            ->map(function (array $e) use ($planCur, $planPrev, $weekdayNames) {
                $add = fn (?array $plan) => $plan ? (int) $plan['days']->filter(fn ($d) => $weekdayNames[$d['date']->dayOfWeekIso - 1] === $e['label'])->sum('total') : 0;

                return ['value' => $e['value'] + $add($planCur), 'prev' => $e['prev'] + $add($planPrev)] + $e;
            });

        $systemDays = $current->groupBy(fn (Booking $b) => $b->starts_at->timezone('America/Santiago')->toDateString())
            ->map(fn ($g, $k) => ['date' => Carbon::parse($k), 'value' => $sum($g), 'count' => $g->count()]);
        $planDays = $planCur ? $planCur['days']->mapWithKeys(fn ($d) => [$d['date']->toDateString() => ['date' => $d['date'], 'value' => $d['total'], 'count' => $d['stays']]]) : collect();

        return view('admin.analytics.index', array_merge([
            'planilla' => $planCur,
            'prevLabel' => $prevStart->format('d/m').($prevStart->isSameDay($prevEnd) ? '' : '–'.$prevEnd->format('d/m')).($end->isFuture() ? ' hasta las '.$prevEnd->format('H:i') : ''),
            'preset' => $preset,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'metric' => $metric,
            'metricLabel' => $metric === 'revenue' ? 'Venta' : 'Reservas',
            'categoryId' => $categoryId,
            'categories' => RoomCategory::orderBy('display_order')->get(),
            'rangeLabel' => $this->rangeLabel($start, $end),

            'kpis' => $this->withPlanilla($this->kpis($current, $previous, $metric), $current, $previous, $planCur, $planPrev),

            'byCategory' => $this->byCategory($current, $previous),
            'byRoom' => $this->rank($current, fn (Booking $b) => $b->room->name, $val, fn (Booking $b) => $b->room->category->name),
            'byWeekday' => $byWeekday,
            'weekdayDates' => $this->weekdayDates($start, $end, $weekdayNames),
            // Venta de cada fecha («13/11» => 873350), para mostrarla suelta bajo su día de la semana.
            'dayValues' => $planDays->union($systemDays)->mapWithKeys(fn ($d) => [$d['date']->format('j/n') => (int) $d['value']])->all(),
            'todayKey' => now('America/Santiago')->format('j/n'),
            'prevShort' => $prevStart->format('j/n').($prevStart->isSameDay($prevEnd) ? '' : ' al '.$prevEnd->format('j/n')),
            'byHour' => $this->buckets($current, fn (Booking $b) => $b->starts_at->timezone('America/Santiago')->hour, $val, range(0, 23)),
            'topDays' => $planDays->union($systemDays)->sortByDesc('value')->take(8)->values(),

            'monthly' => $this->monthlyComparison($metric, $categoryId),
            'projection' => $this->monthProjection($categoryId),
            'operations' => $this->withPlanillaOperations($this->operations($current), $planCur) + $this->pending($start, $end, $categoryId),
            'refreshedAt' => now('America/Santiago'),
            'isLive' => $end->isFuture() || $end->isToday(),
            'paymentMethods' => $this->paymentMethods($current),
            'bookingStatuses' => $current->groupBy('booking_status')->map->count()->sortDesc(),
            'segments' => $this->segments(),
            'returning' => $this->returning($start, $end),
            // "2 x Agua sin gas" y "Agua sin gas" son el mismo extra: se agrupan sin el "N x".
            'extras' => $current->flatMap(fn (Booking $b) => $b->paidAddons())
                ->groupBy(fn ($a) => trim((string) preg_replace('/^\s*\d+\s*x\s+/iu', '', (string) $a->description)))
                ->map(fn ($rows) => ['quantity' => (int) $rows->sum('quantity'), 'value' => (int) $rows->sum('amount')])->sortByDesc('value'),
        ]));
    }

    /**
     * «Cómo llegan»: de dónde vienen las ventas (en línea, asistida, presencial) y por qué canal
     * o anuncio, con su ticket y el cambio contra el período anterior a la misma altura. Sección
     * aparte para ir midiendo la publicidad (12-nov).
     */
    public function channels(Request $request): View
    {
        [$start, $end, $preset] = $this->resolveRange($request);
        [$prevStart, $prevEnd] = $this->previousRange($start, $end, $preset);

        $all = Booking::with(['addons', 'payments', 'adOrigin', 'trackingData'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->whereBetween('starts_at', [$prevStart->copy(), $end->copy()])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale());
        $current = $all->filter(fn (Booking $b) => $this->inRange($b, $start, $end))->values();
        $previous = $all->filter(fn (Booking $b) => $this->inRange($b, $prevStart, $prevEnd))->values();
        $val = fn (Booking $b) => $b->price_final + $b->paidAddonsAmount();

        $byChannel = $this->byChannel($current, $val);
        $prevByChannel = $this->byChannel($previous, $val)['rows']->keyBy('label');
        $total = max(1, (int) $byChannel['rows']->sum('value'));
        $table = $byChannel['rows']->map(function (array $r) use ($prevByChannel, $total) {
            $prev = (int) ($prevByChannel[$r['label']]['value'] ?? 0);

            return $r + [
                'ticket' => $r['count'] ? (int) round($r['value'] / $r['count']) : 0,
                'share' => $r['value'] / $total,
                'prev' => $prev,
                'delta' => $prev > 0 ? (int) round(($r['value'] - $prev) / $prev * 100) : null,
            ];
        });

        return view('admin.analytics.channels', [
            'preset' => $preset,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'rangeLabel' => $this->rangeLabel($start, $end),
            'prevLabel' => $prevStart->format('d/m').($prevStart->isSameDay($prevEnd) ? '' : '–'.$prevEnd->format('d/m')).($end->isFuture() ? ' hasta las '.$prevEnd->format('H:i') : ''),
            'isLive' => $end->isFuture() || $end->isToday(),
            'refreshedAt' => now('America/Santiago'),
            'byOrigin' => $this->byOrigin($current, $val),
            'byChannel' => $byChannel,
            'heardFrom' => $this->heardFrom($current, $val),
            'table' => $table,
        ]);
    }

    /**
     * Una fila por reserva, con todas las dimensiones sueltas (Playroom,
     * categoría, ala, cliente, fecha, precios, pago) para que se pueda armar
     * tablas dinámicas y cruces en Excel/Sheets -- no intentamos adivinar
     * qué cruce quiere ver el usuario, le damos el detalle crudo.
     */
    public function export(Request $request): StreamedResponse
    {
        [$start, $end] = $this->resolveRange($request);
        $categoryId = (int) $request->query('category', 0) ?: null;

        $bookings = Booking::with(['room.category', 'customer', 'addons', 'payments.paymentMethod'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->when($categoryId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_category_id', $categoryId)))
            ->whereBetween('starts_at', [$start->copy(), $end->copy()])
            ->orderBy('starts_at')
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale());

        $filename = 'ventas_hh_motel_'.$start->format('Y-m-d').'_a_'.$end->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($bookings) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM -- sin esto Excel rompe las tildes/ñ
            fputcsv($out, [
                'Código', 'Fecha', 'Hora', 'Día semana', 'Playroom', 'Categoría', 'Ala',
                'Duración (min)', 'Cliente', 'Teléfono', 'Tarifa aplicada',
                'Precio original', 'Descuento', 'Precio final Playroom', 'Extras',
                'Total', 'Métodos de pago', 'Estado reserva', 'Estado pago',
            ]);
            foreach ($bookings as $b) {
                $startsAt = $b->starts_at->timezone('America/Santiago');
                $extrasTotal = (int) $b->paidAddonsAmount();
                fputcsv($out, [
                    $b->code,
                    $startsAt->format('d-m-Y'),
                    $startsAt->format('H:i'),
                    ucfirst($startsAt->locale('es')->isoFormat('dddd')),
                    $b->room->name,
                    $b->room->category->name,
                    $b->room->wing ? ucfirst($b->room->wing) : 'Sin ala',
                    $b->duration_minutes,
                    $b->customer->name,
                    $b->customer->phone_e164,
                    $b->rate_rule_name_snapshot,
                    $b->price_original,
                    $b->discount_amount,
                    $b->price_final,
                    $extrasTotal,
                    $b->price_final + $extrasTotal,
                    $b->payments->where('status', 'aprobado')->pluck('paymentMethod.name')->unique()->implode('; '),
                    $b->booking_status,
                    $b->payment_status,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    protected function resolveRange(Request $request): array
    {
        $tz = 'America/Santiago';
        $preset = (string) $request->query('preset', 'this_month');

        if ($request->filled('from') && $request->filled('to')) {
            $from = Carbon::parse($request->query('from'), $tz)->startOfDay();
            $to = Carbon::parse($request->query('to'), $tz)->endOfDay();

            return [$from, $to, 'custom'];
        }

        $now = now($tz);

        return match ($preset) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay(), 'today'],
            'week' => [$now->copy()->startOfWeek(Carbon::MONDAY), $now->copy()->endOfWeek(Carbon::SUNDAY), 'week'],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay(), '7d'],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay(), '30d'],
            '90d' => [$now->copy()->subDays(89)->startOfDay(), $now->copy()->endOfDay(), '90d'],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth(), 'last_month'],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay(), 'this_year'],
            'all' => [Carbon::parse('2000-01-01', $tz), $now->copy()->endOfDay(), 'all'],
            // Por defecto, el mes en curso hasta hoy (si es día 8, los 8 primeros días del mes).
            default => [$now->copy()->startOfMonth(), $now->copy()->endOfDay(), 'this_month'],
        };
    }

    /**
     * Con qué se compara. Si el rango sigue en curso (incluye hoy), el anterior se corta a la
     * misma altura: hoy hasta esta hora vs ayer hasta la misma hora, y «Este mes» del 1 al 12
     * vs del 1 al 12 del mes pasado. Antes se comparaba un tramo a medias con uno completo
     * y siempre salía en rojo (12-nov).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function previousRange(Carbon $start, Carbon $end, string $preset): array
    {
        $now = now('America/Santiago');
        $live = $end->gt($now);

        if ($preset === 'this_month') {
            $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $prevStart->copy()->addSeconds((int) $start->diffInSeconds($live ? $now : $end));

            return [$prevStart, $prevEnd->min($prevStart->copy()->endOfMonth())];
        }
        $wholeMonth = $start->isSameDay($start->copy()->startOfMonth()) && $end->isSameDay($start->copy()->endOfMonth());
        if ($preset === 'last_month' || ($wholeMonth && ! $live)) {
            $prevStart = $start->copy()->subMonthNoOverflow()->startOfMonth();

            return [$prevStart, $prevStart->copy()->endOfMonth()];
        }

        // Días calendario del rango («Hoy» = 1; antes redondeaba a 2 y comparaba con anteayer).
        $spanDays = max(1, (int) round($start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay())) + 1);
        $prevStart = $start->copy()->subDays($spanDays);
        $prevEnd = $live ? $prevStart->copy()->addSeconds((int) $start->diffInSeconds($now)) : $start->copy()->subSecond();

        return [$prevStart, $prevEnd];
    }

    private function inRange(Booking $b, Carbon $start, Carbon $end): bool
    {
        $local = $b->starts_at->timezone('America/Santiago');

        return $local->betweenIncluded($start, $end);
    }

    protected function rangeLabel(Carbon $start, Carbon $end): string
    {
        return $start->format('d/m/Y').' – '.$end->format('d/m/Y');
    }

    /**
     * @return array<string, array{value: int, prev: int, delta: ?int, is_money: bool}>
     */
    private function kpis(Collection $current, Collection $previous, string $metric): array
    {
        $rev = fn (Collection $c) => (int) $c->sum(fn (Booking $b) => $b->price_final + $b->paidAddonsAmount());
        $disc = fn (Collection $c) => (int) $c->sum('discount_amount');

        $mk = function (int $now, int $prev, bool $money) {
            $delta = $prev > 0 ? (int) round((($now - $prev) / $prev) * 100) : null;

            return ['value' => $now, 'prev' => $prev, 'delta' => $delta, 'is_money' => $money];
        };

        $cRev = $rev($current);
        $pRev = $rev($previous);
        $cCount = $current->count();
        $pCount = $previous->count();

        return [
            'reservas' => $mk($cCount, $pCount, false),
            'venta' => $mk($cRev, $pRev, true),
            'ticket' => $mk($cCount ? (int) round($cRev / $cCount) : 0, $pCount ? (int) round($pRev / $pCount) : 0, true),
            'descuentos' => $mk($disc($current), $disc($previous), true),
        ];
    }

    /**
     * Categorías preferidas: cuántas reservas tuvo cada una en el rango, su parte del total,
     * la venta y cuántas tuvo en el período anterior del mismo largo (para ver si sube o baja).
     */
    private function byCategory(Collection $current, Collection $previous): Collection
    {
        $total = max(1, $current->count());
        $prev = $previous->groupBy(fn (Booking $b) => $b->room->room_category_id)->map->count();

        return $current->groupBy(fn (Booking $b) => $b->room->room_category_id)
            ->map(fn (Collection $g, $id) => [
                'label' => $g->first()->room->category->name,
                'count' => $g->count(),
                'share' => $g->count() / $total,
                'value' => (int) $g->sum(fn (Booking $b) => $b->price_final + $b->paidAddonsAmount()),
                'prev' => (int) ($prev[$id] ?? 0),
            ])
            ->sortByDesc('count')->values();
    }

    private function rank(Collection $rows, callable $key, callable $val, ?callable $sub = null): Collection
    {
        return $rows->groupBy($key)
            ->map(fn ($g, $k) => [
                'label' => $k,
                'sub' => $sub ? $sub($g->first()) : null,
                'value' => (int) $g->sum($val),
                'count' => $g->count(),
            ])
            ->sortByDesc('value')
            ->values();
    }

    /**
     * Un valor por bucket (día de semana, hora…) para el período actual y el
     * anterior, en el orden fijo de $order.
     */
    private function overlay(Collection $current, Collection $previous, callable $key, callable $val, array $order): Collection
    {
        $agg = function (Collection $c) use ($key, $val) {
            $out = [];
            foreach ($c as $b) {
                $k = $key($b);
                $out[$k] = ($out[$k] ?? 0) + $val($b);
            }

            return $out;
        };
        $cur = $agg($current);
        $prev = $agg($previous);

        return collect($order)->map(fn ($label) => [
            'label' => $label,
            'value' => (int) ($cur[$label] ?? 0),
            'prev' => (int) ($prev[$label] ?? 0),
        ]);
    }

    /**
     * Qué fechas del rango (hasta hoy) caen en cada día de la semana: el gráfico suma todos
     * los lunes, martes… y sin decir cuáles no se entendía de qué días hablaba (12-nov).
     *
     * @return array<string, list<string>> ['Lunes' => ['2/11', '9/11'], ...]
     */
    private function weekdayDates(Carbon $start, Carbon $end, array $names): array
    {
        $out = array_fill_keys($names, []);
        $last = $end->copy()->min(now('America/Santiago')->endOfDay());
        if ($last->diffInDays($start, true) > 120) {
            return $out; // rangos largos: demasiadas fechas para mostrar
        }
        for ($d = $start->copy()->startOfDay(); $d->lte($last); $d->addDay()) {
            $out[$names[$d->dayOfWeekIso - 1]][] = $d->format('j/n');
        }

        return $out;
    }

    private function buckets(Collection $rows, callable $key, callable $val, array $keys): Collection
    {
        $out = array_fill_keys($keys, 0);
        foreach ($rows as $b) {
            $k = $key($b);
            if (array_key_exists($k, $out)) {
                $out[$k] += $val($b);
            }
        }

        return collect($keys)->map(fn ($k) => ['key' => $k, 'value' => (int) $out[$k]]);
    }

    /**
     * Comparativo de los últimos 12 meses con la métrica elegida.
     */
    private function monthlyComparison(string $metric, ?int $categoryId): array
    {
        $firstMonth = now('America/Santiago')->startOfMonth()->subMonths(11);

        $bookings = Booking::with(['addons', 'payments'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->when($categoryId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_category_id', $categoryId)))
            ->where('starts_at', '>=', $firstMonth->copy())
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale());

        $val = fn (Booking $b) => $metric === 'revenue' ? $b->price_final + $b->paidAddonsAmount() : 1;

        // Meses antes del sistema: se completan con la planilla histórica cargada (solo sin
        // filtro de categoría; la planilla no trae las categorías de hoy). Antes salían en $0.
        // La caché solo guarda datos simples (config cache.serializable_classes = false): se guarda
        // el mes como texto y se vuelve a armar la fecha al leer.
        $planilla = $categoryId ? collect() : collect(Cache::remember('analytics.planilla_months.v2', self::SLOW_BLOCK_SECONDS,
            fn () => app(HistoricalDataService::class)->monthsForHistory()->map(fn (array $m) => ['month' => $m['month']->format('Y-m')] + $m)->all()))
            ->map(fn (array $m) => ['month' => Carbon::parse($m['month'].'-01', 'America/Santiago')] + $m)
            ->keyBy(fn (array $m) => $m['month']->format('Y-m'));

        $monthly = collect();
        $prev = null;

        for ($i = 11; $i >= 0; $i--) {
            $month = now('America/Santiago')->startOfMonth()->subMonths($i);
            $rows = $bookings->filter(fn (Booking $b) => $b->starts_at->timezone('America/Santiago')->isSameMonth($month));
            $value = (int) $rows->sum($val);
            $count = $rows->count();
            $source = 'sistema';
            $old = $planilla->get($month->format('Y-m'));
            if ($old) {
                // Igual que las tarjetas: planilla y sistema se suman (en producción no se pisan).
                $value += $metric === 'revenue' ? (int) $old['total'] : (int) $old['rooms'];
                $source = $count === 0 ? 'planilla' : 'planilla + sistema';
                $count += (int) $old['rooms'];
            }
            // Los meses vacíos del comienzo (antes de cualquier dato) no se muestran.
            if ($monthly->isEmpty() && $count === 0 && $i > 0) {
                continue;
            }

            $delta = ($prev !== null && $prev > 0) ? (int) round((($value - $prev) / $prev) * 100) : null;

            $monthly->push([
                'label' => ucfirst($month->locale('es')->isoFormat('MMM YYYY')),
                'count' => $count,
                'value' => $value,
                'delta_pct' => $delta,
                'source' => $source,
            ]);
            $prev = $value;
        }

        return [
            'rows' => $monthly,
            'max' => (int) $monthly->max('value'),
        ];
    }

    /**
     * Proyección de venta a fin del mes calendario en curso: ritmo diario
     * (venta hasta hoy / días transcurridos) × días del mes, con piso en lo
     * que ya está agendado para el resto del mes.
     */
    private function monthProjection(?int $categoryId): array
    {
        $tz = 'America/Santiago';
        $now = now($tz);
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $bookings = Booking::with(['addons', 'payments'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->when($categoryId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_category_id', $categoryId)))
            ->whereBetween('starts_at', [$monthStart->copy(), $monthEnd->copy()])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale());

        $rev = fn (Booking $b) => $b->price_final + $b->paidAddonsAmount();

        $soFar = (int) $bookings->filter(fn (Booking $b) => $b->starts_at->timezone($tz)->lte($now))->sum($rev);
        $bookedRest = (int) $bookings->filter(fn (Booking $b) => $b->starts_at->timezone($tz)->gt($now))->sum($rev);

        // Mismo cálculo que el resumen mensual (App\Support\SalesProjection): solo días cerrados.
        $byDay = $bookings->groupBy(fn (Booking $b) => $b->starts_at->timezone($tz)->toDateString())->map(fn ($g) => (int) $g->sum($rev));
        $daily = collect(range(1, $now->daysInMonth))->map(fn ($d) => ['date' => $monthStart->copy()->day($d), 'total' => $byDay[$monthStart->copy()->day($d)->toDateString()] ?? 0]);
        $p = SalesProjection::forMonth($daily, $monthStart);
        $base = $p['closed_days'] > 0 ? $p['simple'] : 0;

        return [
            'label' => ucfirst($monthStart->locale('es')->isoFormat('MMMM YYYY')),
            'so_far' => $soFar,
            'booked_rest' => $bookedRest,
            // Nunca baja de lo vendido más lo ya agendado para el resto del mes.
            'projected' => max($base, $soFar + $bookedRest),
            'by_weekday' => $p['closed_days'] > 0 ? max($p['by_weekday'], $soFar + $bookedRest) : null,
            'per_day' => $p['per_day'] ?? 0,
            'closed_days' => $p['closed_days'],
            'days_in_month' => $p['days'],
        ];
    }

    /**
     * Cuántos llegan por cada vía: reserva en línea (catálogo), ingreso
     * presencial y reserva tomada por recepción. Las antiguas sin dato quedan
     * aparte para no inflar ninguna de las tres.
     *
     * @return array{rows: Collection, total: int}
     */
    private function byOrigin(Collection $bookings, callable $val): array
    {
        $rows = collect(['catalogo' => 'Reserva en línea', 'recepcion' => 'Reserva asistida', 'presencial' => 'Presencial', '' => 'Sin dato (antiguas)'])
            ->map(function (string $label, string $key) use ($bookings, $val) {
                $group = $bookings->filter(fn (Booking $b) => (string) $b->origin === $key);

                return ['key' => $key, 'label' => $label, 'count' => $group->count(), 'value' => (int) $group->sum($val)];
            })
            ->filter(fn (array $r) => $r['count'] > 0 || $r['key'] !== '')
            ->values();

        return ['rows' => $rows, 'total' => $bookings->count()];
    }

    /**
     * «Descuentos y upsells» (soporte), rehecha el 30-nov para que se entienda a la primera:
     * arriba conclusiones en palabras simples; por cupón, cuántos eran clientes nuevos (según
     * planillas + sistema) comparado con las estadías sin descuento; y los upsells contados solo
     * cuando se ofrecieron y aceptaron en el cuadro, con su tasa de aceptación. Los packs, horas
     * adicionales y subidas de categoría cargadas a mano van aparte: son venta, no upsell.
     */
    public function discounts(Request $request): View
    {
        [$start, $end, $preset] = $this->resolveRange($request);
        $money = fn (int $n) => '$'.number_format($n, 0, ',', '.');
        $pct = fn (float $x) => number_format($x * 100, 0).'%';

        $bookings = Booking::with(['addons.combo', 'payments', 'coupon', 'customer', 'room.category'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->whereBetween('starts_at', [$start->copy()->subDay(), $end->copy()->addDay()])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale() && $this->inRange($b, $start, $end))
            ->values();

        $history = $this->customerHistory($bookings);
        $isWeekday = fn (Booking $b) => in_array($b->starts_at->copy()->timezone('America/Santiago')->dayOfWeekIso, [1, 2, 3, 4], true);
        $stats = function (Collection $c) use ($isWeekday, $history): array {
            $n = $c->count();
            $sale = (int) $c->sum(fn (Booking $b) => $b->price_final + $b->paidAddonsAmount());
            $extras = (int) $c->sum(fn (Booking $b) => $b->paidAddonsAmount());
            $new = $c->filter(fn (Booking $b) => $history[$b->id]['new'] ?? false)->count();
            $back = $c->filter(fn (Booking $b) => $history[$b->id]['back'] ?? false)->count();

            return [
                'count' => $n,
                'discount' => (int) $c->sum('discount_amount'),
                'sale' => $sale,
                'ticket' => $n ? (int) round($sale / $n) : 0,
                'extras_per_stay' => $n ? (int) round($extras / $n) : 0,
                'weekday' => $n ? $c->filter($isWeekday)->count() / $n : 0,
                'new' => $new,
                'new_share' => $n ? $new / $n : 0,
                'back' => $back,
                'back_share' => $n ? $back / $n : 0,
            ];
        };

        $discounted = $bookings->filter(fn (Booking $b) => (int) $b->discount_amount > 0)->values();
        $plain = $bookings->filter(fn (Booking $b) => (int) $b->discount_amount === 0)->values();
        $all = $stats($bookings);
        $total = $stats($discounted);
        $plainStats = $stats($plain);
        $plainWeekday = $stats($plain->filter($isWeekday)->values());

        // Veredicto por cupón: ¿trae más clientes nuevos que una estadía cualquiera sin descuento?
        $base = $plainStats['new_share'];
        $verdict = function (array $s) use ($base): array {
            if ($s['count'] < 5) {
                return ['tone' => 'gray', 'text' => 'Pocos datos'];
            }
            if ($s['new_share'] >= $base + 0.10) {
                return ['tone' => 'green', 'text' => 'Trae clientes nuevos'];
            }
            if ($s['new_share'] < $base - 0.05) {
                return ['tone' => 'red', 'text' => 'Lo usan clientes que ya venían'];
            }

            return ['tone' => 'yellow', 'text' => 'Igual que sin descuento'];
        };

        $byCoupon = $discounted
            ->groupBy(fn (Booking $b) => $b->coupon?->internal_name ?: ($b->coupon_code_snapshot ?: 'Ajuste manual (sin cupón)'))
            ->map(function (Collection $g, string $label) use ($stats, $verdict) {
                $s = ['label' => $label] + $stats($g);
                $s['verdict'] = $verdict($s);
                $s['cost_per_new'] = $s['new'] > 0 ? (int) round($s['discount'] / $s['new']) : null;

                return $s;
            })
            ->sortByDesc('discount')->values();

        // Upsells de verdad: los aceptados en el cuadro (quedan marcados en el consumo).
        $addons = $bookings->flatMap(fn (Booking $b) => $b->paidAddons());
        $impressions = UpsellImpression::whereBetween('created_at', [$start, $end])->get();
        $upsellRows = UpsellOffer::with('combo')->orderBy('display_order')->orderBy('id')->get()
            ->map(function (UpsellOffer $o) use ($addons, $impressions) {
                $sold = $addons->filter(fn ($a) => (int) $a->upsell_offer_id === (int) $o->id);
                $shown = $impressions->where('upsell_offer_id', $o->id);

                return [
                    'name' => $o->name,
                    'type' => ['category_upgrade' => 'Subir categoría', 'time_extension' => 'Más tiempo', 'combo' => 'Pack'][$o->type] ?? $o->type,
                    'active' => (bool) $o->is_active,
                    'offered' => $shown->count(),
                    'accepted_offered' => $shown->where('accepted', true)->count(),
                    'sold' => $sold->count(),
                    'amount' => (int) $sold->sum('amount'),
                ];
            })
            ->filter(fn (array $r) => $r['active'] || $r['sold'] > 0 || $r['offered'] > 0)
            ->values();
        $offeredTotal = (int) $upsellRows->sum('offered');
        $upsellTotal = [
            'sold' => (int) $upsellRows->sum('sold'),
            'amount' => (int) $upsellRows->sum('amount'),
            'offered' => $offeredTotal,
            'rate' => $offeredTotal > 0 ? $upsellRows->sum('accepted_offered') / $offeredTotal : null,
        ];

        // Ventas adicionales que no pasaron por el cuadro (recepción las cargó directo).
        $loose = $addons->filter(fn ($a) => ! $a->upsell_offer_id);
        $packs = $loose->filter(fn ($a) => $a->combo_id)
            ->groupBy(fn ($a) => $a->combo?->name ?? preg_replace('/\s*\(.*$/', '', (string) $a->description))
            ->map(fn (Collection $g, string $name) => ['name' => $name, 'units' => (int) $g->sum('quantity'), 'amount' => (int) $g->sum('amount')])
            ->sortByDesc('amount')->values();
        $hours = $loose->filter(fn ($a) => ! $a->combo_id && ! $a->product_id && preg_match('/^hora (adicional|extra)/iu', (string) $a->description));
        $ups = $loose->filter(fn ($a) => ! $a->combo_id && ! $a->product_id && preg_match('/^sube a\b/iu', (string) $a->description));
        $otherSales = [
            'packs' => $packs,
            'hours' => ['count' => $hours->count(), 'amount' => (int) $hours->sum('amount')],
            'ups' => ['count' => $ups->count(), 'amount' => (int) $ups->sum('amount')],
        ];

        // Conclusiones en palabras simples, de lo más importante a lo menos.
        $notes = [];
        if ($all['count'] > 0) {
            $notes[] = 'Se regalaron <b>'.$money($total['discount']).'</b> en descuentos: '.$total['count'].' de '.$all['count'].' estadías ('.$pct($total['count'] / $all['count']).') usaron uno. Es el '.number_format($total['discount'] / max(1, $all['sale']) * 100, 1, ',', '.').'% de la venta.';
            if ($plainStats['count'] > 0) {
                $notes[] = 'Sin descuento, '.$pct($base).' de las estadías son de clientes que vienen por primera vez. Un cupón sirve para atraer gente nueva si supera claramente ese número.';
            }
            foreach ($byCoupon->filter(fn ($r) => $r['count'] >= 5)->take(4) as $r) {
                $line = '<b>'.e($r['label']).'</b>: '.$r['count'].' estadías y '.$money($r['discount']).' regalados. '.$r['new'].' eran clientes nuevos ('.$pct($r['new_share']).')';
                $line .= match ($r['verdict']['tone']) {
                    'green' => ', más que sin descuento: está atrayendo gente nueva.',
                    'red' => ', menos que sin descuento: lo aprovechan sobre todo clientes que igual venían.',
                    default => ', parecido a sin descuento: no se nota que atraiga más gente nueva.',
                };
                if ($r['cost_per_new']) {
                    $line .= ' Cada cliente nuevo costó '.$money($r['cost_per_new']).' en descuento.';
                }
                if ($plainStats['extras_per_stay'] > 0 && $r['extras_per_stay'] < $plainStats['extras_per_stay'] / 2) {
                    $line .= ' Casi no consumen extras ('.$money($r['extras_per_stay']).' por estadía contra '.$money($plainStats['extras_per_stay']).' sin descuento).';
                }
                $notes[] = $line;
            }
        }
        if ($upsellTotal['offered'] > 0) {
            $notes[] = 'Upsells: el cuadro se mostró con '.$upsellTotal['offered'].' ofertas y se aceptaron '.$upsellRows->sum('accepted_offered').' ('.$pct((float) $upsellTotal['rate']).'). En el rango suman '.$money($upsellTotal['amount']).'.';
        } else {
            $notes[] = $upsellTotal['sold'] > 0
                ? 'Upsells: se aceptaron '.$upsellTotal['sold'].' en el cuadro, por '.$money($upsellTotal['amount']).'. Desde el 30-nov también se cuenta cuántas veces se ofrecen, para sacar el porcentaje que acepta.'
                : 'Upsells: en el rango nadie aceptó uno en el cuadro. Desde el 30-nov se cuenta cuántas veces se ofrecen, para saber si es que no se ofrecen o que no se aceptan.';
        }
        $packUnits = (int) $packs->sum('units');
        if ($packUnits > 0 || $otherSales['hours']['count'] > 0) {
            $notes[] = 'Aparte del cuadro, recepción vendió '.$packUnits.' packs ('.$money((int) $packs->sum('amount')).') y '.$otherSales['hours']['count'].' horas adicionales durante la estadía ('.$money($otherSales['hours']['amount']).'). Es venta buena, pero no cuenta como upsell porque no pasó por el cuadro.';
        }

        return view('admin.analytics.discounts', [
            'preset' => $preset,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'rangeLabel' => $this->rangeLabel($start, $end),
            'isLive' => $end->isFuture() || $end->isToday(),
            'refreshedAt' => now('America/Santiago'),
            'notes' => $notes,
            'all' => $all,
            'plain' => $plainStats,
            'plainWeekday' => $plainWeekday,
            'total' => $total,
            'byCoupon' => $byCoupon,
            'upsellRows' => $upsellRows,
            'upsellTotal' => $upsellTotal,
            'otherSales' => $otherSales,
            'impressionsSince' => UpsellImpression::min('created_at'),
        ]);
    }

    /**
     * Por cada reserva: si el titular venía por primera vez y si volvió después. Usa el historial
     * unificado (planillas + sistema, la persona es su RUT) y además las reservas del sistema del
     * mismo cliente, para quien no tiene RUT válido.
     *
     * @return array<int, array{new: bool, back: bool}>
     */
    private function customerHistory(Collection $bookings): array
    {
        if ($bookings->isEmpty()) {
            return [];
        }
        $tz = 'America/Santiago';
        $ruts = $bookings->mapWithKeys(fn (Booking $b) => [$b->id => ($b->customer?->rut && Rut::isValid((string) $b->customer->rut)) ? Rut::normalize((string) $b->customer->rut) : null]);
        $wanted = $ruts->filter()->unique()->flip();
        $days = collect(app(UnifiedCustomerData::class)->load()['visits'])
            ->filter(fn (array $v) => isset($wanted[$v['person']]))
            ->groupBy('person')
            ->map(fn (Collection $g) => $g->map(fn (array $v) => $v['at']->copy()->timezone($tz)->toDateString())->unique()->values());
        $own = Booking::whereIn('customer_id', $bookings->pluck('customer_id')->filter()->unique())
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW'])
            ->where('starts_at', '<=', now())
            ->get(['id', 'customer_id', 'starts_at'])
            ->groupBy('customer_id')
            ->map(fn (Collection $g) => $g->map(fn (Booking $o) => $o->starts_at->copy()->timezone($tz)->toDateString())->unique()->values());

        return $bookings->mapWithKeys(function (Booking $b) use ($ruts, $days, $own, $tz) {
            $day = $b->starts_at->copy()->timezone($tz)->toDateString();
            $seen = ($days[$ruts[$b->id]] ?? collect())->concat($own[$b->customer_id] ?? collect());

            return [$b->id => [
                'new' => ! $seen->contains(fn (string $d) => $d < $day),
                'back' => $seen->contains(fn (string $d) => $d > $day),
            ]];
        })->all();
    }

    /**
     * «¿Cómo nos conoció?» de las ventas de recepción (presencial y asistida): lo que el cliente
     * contesta al ingresar. Muestra también cuántas no se preguntaron, para ver si se está usando.
     *
     * @return array{rows: Collection, asked: int, total: int}
     */
    private function heardFrom(Collection $bookings, callable $val): array
    {
        $reception = $bookings->filter(fn (Booking $b) => in_array($b->origin, ['presencial', 'recepcion'], true));
        $answered = $reception->filter(fn (Booking $b) => filled($b->heard_from));
        $rows = $answered->groupBy('heard_from')
            ->map(fn (Collection $g, string $key) => [
                'key' => $key,
                'label' => Booking::HEARD_FROM_LABELS[$key] ?? $key,
                'count' => $g->count(),
                'value' => (int) $g->sum(fn (Booking $b) => $val($b)),
            ])
            ->sortByDesc('count')->values();

        return ['rows' => $rows, 'asked' => $answered->count(), 'total' => $reception->count()];
    }

    /**
     * Ventas por canal de marketing (Meta, Google, sitio, presencial…) y, dentro de Meta,
     * por anuncio. Usa lo que el sistema averigua en GHL por teléfono: las reservas sin
     * ese dato quedan en su origen de siempre.
     *
     * @return array{rows: Collection, total: int}
     */
    private function byChannel(Collection $bookings, callable $val): array
    {
        $rows = $bookings
            ->map(fn (Booking $b) => [$b, ...Attribution::channelOf($b)])
            ->groupBy(fn (array $row) => $row[1])
            ->map(function (Collection $group, string $channel) use ($val) {
                $ads = $group->filter(fn (array $r) => $r[2] !== null)
                    ->groupBy(fn (array $r) => $r[2])
                    ->map(fn (Collection $g, string $ad) => ['label' => $ad, 'count' => $g->count(), 'value' => (int) $g->sum(fn (array $r) => $val($r[0]))])
                    ->sortByDesc('value')->values();

                return ['label' => $channel, 'count' => $group->count(), 'value' => (int) $group->sum(fn (array $r) => $val($r[0])), 'ads' => $ads];
            })
            ->sortByDesc('value')->values();

        return ['rows' => $rows, 'total' => $bookings->count()];
    }

    private function operations(Collection $bookings): array
    {
        $revenue = (int) $bookings->sum(fn (Booking $b) => $b->price_final + $b->paidAddonsAmount());
        $collected = (int) $bookings->sum(fn (Booking $b) => $b->payments->where('status', 'aprobado')->sum('amount'));

        return [
            'revenue' => $revenue,
            'collected' => $collected,
            'addons' => (int) $bookings->sum(fn (Booking $b) => $b->paidAddonsAmount()),
            'cancelled' => 0,
        ];
    }

    /**
     * Lo de la planilla de recepción dentro del rango (solo fechas cargadas en ella, que son
     * anteriores al sistema). Null si no hay nada.
     *
     * @return ?array{stays: int, total: int, extras: int, from: Carbon, until: Carbon, days: Collection}
     */
    private function planilla(Carbon $start, Carbon $end): ?array
    {
        $lines = HistoricalSale::query()
            ->whereBetween('sold_on', [$start->toDateString(), $end->toDateString()])
            ->get(['sold_on', 'sale_type', 'detail', 'notes', 'amount_main', 'amount_extras']);
        if ($lines->isEmpty()) {
            return null;
        }
        $total = fn (Collection $c) => (int) $c->sum(fn (HistoricalSale $l) => $l->total());

        return [
            'stays' => $lines->where('sale_type', 'ALOJAMIENTO')->count(),
            'total' => $total($lines),
            'extras' => $total($lines->filter(fn (HistoricalSale $l) => in_array($l->concept(), ['extras', 'hora_extra', 'persona_adicional', 'servicios'], true))),
            'from' => Carbon::parse($lines->min('sold_on')),
            'until' => Carbon::parse($lines->max('sold_on')),
            'days' => $lines->groupBy(fn (HistoricalSale $l) => $l->sold_on->toDateString())
                ->map(fn (Collection $g, string $d) => ['date' => Carbon::parse($d, 'America/Santiago'), 'total' => $total($g), 'stays' => $g->where('sale_type', 'ALOJAMIENTO')->count()])
                ->values(),
        ];
    }

    /** Suma la planilla a reservas, venta y ticket (actual y período anterior). */
    private function withPlanilla(array $kpis, Collection $current, Collection $previous, ?array $planCur, ?array $planPrev): array
    {
        if (! $planCur && ! $planPrev) {
            return $kpis;
        }
        $mk = function (int $now, int $prev, bool $money) {
            return ['value' => $now, 'prev' => $prev, 'delta' => $prev > 0 ? (int) round((($now - $prev) / $prev) * 100) : null, 'is_money' => $money];
        };
        $count = [$kpis['reservas']['value'] + ($planCur['stays'] ?? 0), $kpis['reservas']['prev'] + ($planPrev['stays'] ?? 0)];
        $revenue = [$kpis['venta']['value'] + ($planCur['total'] ?? 0), $kpis['venta']['prev'] + ($planPrev['total'] ?? 0)];

        return [
            'reservas' => $mk($count[0], $count[1], false),
            'venta' => $mk($revenue[0], $revenue[1], true),
            'ticket' => $mk($count[0] ? (int) round($revenue[0] / $count[0]) : 0, $count[1] ? (int) round($revenue[1] / $count[1]) : 0, true),
            'descuentos' => $kpis['descuentos'],
        ] + $kpis;
    }

    private function withPlanillaOperations(array $ops, ?array $plan): array
    {
        if (! $plan) {
            return $ops;
        }

        return ['revenue' => $ops['revenue'] + $plan['total'], 'collected' => $ops['collected'] + $plan['total'], 'addons' => $ops['addons'] + $plan['extras']] + $ops;
    }

    /**
     * Lo que falta por cobrar: estadías del rango (no canceladas, vencidas ni no-show) cuyo
     * precio más consumos supera lo pagado. Antes se calculaba solo sobre las ya pagadas
     * completas, así que siempre daba $0 (12-nov).
     *
     * @return array{balance: int, balance_count: int}
     */
    private function pending(Carbon $start, Carbon $end, ?int $categoryId): array
    {
        $owing = Booking::with(['payments', 'addons'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW'])
            ->when($categoryId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('room_category_id', $categoryId)))
            ->whereBetween('starts_at', [$start->copy(), $end->copy()])
            ->get()
            ->map(fn (Booking $b) => max(0, $b->price_final + (int) $b->addons->sum('amount')
                - (int) $b->payments->where('status', 'aprobado')->sum('amount')))
            ->filter(fn (int $due) => $due > 0);

        return ['balance' => (int) $owing->sum(), 'balance_count' => $owing->count()];
    }

    private function paymentMethods(Collection $bookings): Collection
    {
        $totals = $bookings->flatMap->payments->where('status', 'aprobado')->groupBy(fn ($payment) => $payment->paymentMethod?->name ?? 'Sin método')->map(fn ($rows) => (int) $rows->sum('amount'));
        $methods = PaymentMethod::where('is_active', true)->orderBy('name')->pluck('name');

        return $methods->mapWithKeys(fn ($name) => [$name => (int) ($totals[$name] ?? 0)])->sortDesc();
    }

    /**
     * De las personas que vinieron en el rango (planilla + sistema, por RUT), cuántas «volvieron»:
     * ya habían venido antes del rango o vinieron 2 o más días distintos dentro de él. Es la misma
     * regla de «Repiten» de Analytics → Clientes, así las dos pantallas muestran la misma cifra.
     * Se recalcula en cada carga, no depende del filtro de categoría.
     */
    private function returning(Carbon $start, Carbon $end): array
    {
        return Cache::remember('analytics.returning.'.$start->toDateString().'.'.$end->toDateString(), self::SLOW_BLOCK_SECONDS, fn () => $this->computeReturning($start, $end));
    }

    private function computeReturning(Carbon $start, Carbon $end): array
    {
        ['visits' => $visits] = app(UnifiedCustomerData::class)->load();
        $startDay = $start->toDateString();
        $endDay = $end->toDateString();
        $days = $visits->groupBy('person')->map(fn (Collection $rows) => $rows->map(fn ($v) => $v['at']->toDateString())->unique()->sort()->values());
        $people = $visits->filter(fn ($v) => $v['at']->between($start, $end))->pluck('person')->unique()->values();
        $back = $people->filter(fn ($p) => $days[$p]->first() < $startDay || $days[$p]->filter(fn ($d) => $d >= $startDay && $d <= $endDay)->count() >= 2)->count();

        return ['people' => $people->count(), 'back' => $back, 'pct' => $people->count() ? (int) round($back / $people->count() * 100) : 0];
    }

    /**
     * Cuántos clientes hay de cada segmento. Misma regla que Customer::segment(), pero con todo
     * cargado de una vez (antes era una consulta por cliente: Analytics tardaba 11–14 s, 10-dic)
     * y guardado unos minutos, porque no cambia de un minuto a otro.
     */
    private function segments(): array
    {
        return Cache::remember('analytics.segments', self::SLOW_BLOCK_SECONDS, function () {
            $counts = ['nuevo' => 0, 'frecuente' => 0, 'ocasional' => 0, 'esporadico' => 0];
            $rules = CustomerSegmentRule::orderByDesc('stars')->orderByDesc('minimum_stays')->get();
            $staysByCustomer = Booking::query()->whereNotNull('customer_id')
                ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
                ->where('starts_at', '<=', now())
                ->orderBy('starts_at')
                ->get(['customer_id', 'starts_at'])
                ->groupBy('customer_id')
                ->map(fn (Collection $rows) => $rows->pluck('starts_at')->values());
            $customers = Customer::query()->get(['id', 'rut']);

            $planilla = collect();
            if (Schema::hasTable('historical_guests')) {
                $ruts = $customers->pluck('rut')->filter()->unique()->values();
                foreach ($ruts->chunk(500) as $chunk) {
                    $planilla = $planilla->union(app(HistoricalCustomerAnalysis::class)->visitDates($chunk->all()));
                }
            }

            foreach ($customers as $customer) {
                $stays = $staysByCustomer->get($customer->id) ?? collect();
                if (filled($customer->rut)) {
                    $stays = Customer::mergePlanillaVisits($stays, $planilla->get(Rut::normalize((string) $customer->rut)) ?? collect());
                }
                $counts[Customer::classifyStays($stays, $rules)['type']]++;
            }

            return $counts;
        });
    }
}
