<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\CounterSale;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Detalle de ventas del día en el formato de la planilla de recepción, sacado del
 * sistema. Las ventas se agrupan por el DÍA DE LA ESTADÍA (no por el día del cobro):
 * una reserva online se paga el día en que se hace, pero en la planilla va el día
 * del check-in. Así la planilla se copia desde acá y no se digita a mano.
 */
class DailySalesDetailController extends Controller
{
    private const TZ = 'America/Santiago';

    private const GROUPS = [
        'debito' => 'Tarjeta · máquina (débito)',
        'credito' => 'Tarjeta · máquina (crédito)',
        'mercado_pago' => 'Mercado Pago · online',
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia',
    ];

    private const TYPES = ['todo' => 'Todo', 'playrooms' => 'Playrooms', 'productos' => 'Productos'];

    public function show(Request $request, ?string $date = null): View|StreamedResponse
    {
        try {
            $day = $date ? Carbon::createFromFormat('Y-m-d', $date, self::TZ)->startOfDay() : now(self::TZ)->startOfDay();
        } catch (\Throwable) {
            abort(404);
        }
        // 2026-13-45 "se corrige solo" a otra fecha: una fecha que no existe es un 404.
        abort_if($date && $day->format('Y-m-d') !== $date, 404);
        $end = $day->copy()->endOfDay();
        $type = (string) $request->query('tipo');
        $type = array_key_exists($type, self::TYPES) ? $type : 'todo';
        $method = (string) $request->query('medio');
        $method = array_key_exists($method, self::GROUPS) ? $method : '';

        $bookings = Booking::with(['room.category', 'customer', 'payments.paymentMethod', 'addons.combo.items.product'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW'])
            // Con check-in, o pagada aunque recepción no haya marcado la llegada (la planilla igual la anota).
            ->where(fn ($q) => $q->whereNotNull('checked_in_at')->orWhereHas('payments', fn ($p) => $p->where('status', 'aprobado')))
            ->whereBetween('starts_at', [$day->copy(), $end])
            ->orderBy('starts_at')
            ->get();

        // Una fila por cobro, como la planilla. Una venta sin pagos igual aparece (monto 0).
        $rows = $bookings->flatMap(function (Booking $b) use ($day) {
            $approved = $b->payments->where('status', 'aprobado')->sortBy('created_at')->values();
            $extras = (int) $b->paidAddonsAmount();
            $base = [
                'start' => $b->starts_at->copy()->timezone(self::TZ),
                'code' => $b->code,
                'customer' => $b->customer?->name,
                'doc' => $b->customer?->documentNumber(),
                'room' => $b->room->name,
                'category' => $b->room->category->name,
                'lodging' => (int) $b->price_final,
                'extras' => $extras,
                'products' => $b->paidAddons()->map(fn (BookingAddon $a) => $a->description)->implode(', '),
                'total' => (int) $b->price_final + $extras,
                'no_checkin' => $b->checked_in_at === null,
                'counter' => false,
            ];
            if ($approved->isEmpty()) {
                return [$base + ['first' => true, 'method' => '— sin cobro —', 'code_m' => null, 'amount' => 0, 'voucher' => '', 'receipt' => '', 'paid_at' => null, 'prepaid' => false]];
            }

            return $approved->map(function (Payment $p, int $i) use ($base, $day) {
                $paidAt = $p->created_at->copy()->timezone(self::TZ);

                return $base + [
                    'first' => $i === 0,
                    'method' => self::GROUPS[$p->paymentMethod?->code] ?? (string) $p->paymentMethod?->name,
                    'code_m' => $p->paymentMethod?->code,
                    'amount' => (int) $p->amount,
                    'voucher' => trim((string) $p->voucher_number),
                    'receipt' => trim((string) $p->receipt_number),
                    'paid_at' => $paidAt,
                    // Cobrado otro día (típico de una reserva online prepagada).
                    'prepaid' => ! $paidAt->isSameDay($day),
                ];
            })->all();
        })->values();

        // Ventas sueltas (productos y packs sin reserva): una fila cada una, como extras.
        $sales = CounterSale::paidBetween($day->copy(), $end);
        $counter = $sales->map(function (CounterSale $s) {
            $paidAt = $s->paid_at->copy()->timezone(self::TZ);

            return [
                'start' => $paidAt, 'code' => $s->code,
                'customer' => trim(($s->buyer_name ? $s->buyer_name.' · ' : '').$s->itemsLabel()),
                'doc' => null, 'room' => 'Venta suelta', 'category' => 'Venta suelta',
                'products' => '', 'lodging' => 0, 'extras' => (int) $s->amount, 'total' => (int) $s->amount,
                'no_checkin' => false, 'counter' => true, 'first' => true,
                'method' => self::GROUPS[$s->paymentMethod?->code] ?? (string) $s->paymentMethod?->name,
                'code_m' => $s->paymentMethod?->code, 'amount' => (int) $s->amount,
                'voucher' => trim((string) $s->voucher_number), 'receipt' => trim((string) $s->receipt_number),
                'paid_at' => $paidAt, 'prepaid' => false,
            ];
        });
        // En pantalla, lo último que se vendió va arriba; el orden es estable, así los cobros de una venta quedan juntos.
        $rows = $rows->concat($counter)->sortByDesc(fn ($r) => $r['start']->getTimestamp())->values();

        if ($type === 'playrooms') {
            $rows = $rows->where('counter', false)->values();
        }
        $lines = $this->productLines($bookings, $sales);

        // Los totales por medio son los botones del filtro: se calculan antes de aplicarlo.
        $byMethod = collect(self::GROUPS)->map(fn ($label, $code) => [
            'label' => $label,
            'count' => $type === 'productos'
                ? $lines->filter(fn ($l) => in_array($code, $l['codes'], true))->count()
                : $rows->where('code_m', $code)->count(),
            'total' => $type === 'productos'
                // Una línea pagada con dos medios no se puede repartir: cuenta en ambos.
                ? (int) $lines->filter(fn ($l) => in_array($code, $l['codes'], true))->sum('amount')
                : (int) $rows->where('code_m', $code)->sum('amount'),
        ])->filter(fn ($g) => $g['count'] > 0);

        if ($method !== '') {
            $lines = $lines->filter(fn ($l) => in_array($method, $l['codes'], true))->values();
            // Al filtrar, la primera fila que queda de cada venta vuelve a mostrar sus datos.
            $seen = [];
            $rows = $rows->where('code_m', $method)->values()->map(function (array $r) use (&$seen) {
                $r['first'] = ! isset($seen[$r['code']]);
                $seen[$r['code']] = true;

                return $r;
            });
        }
        $stays = $rows->where('first', true);
        $products = $lines->groupBy('name')->map(fn (Collection $g, string $name) => [
            'name' => $name, 'units' => (int) $g->sum('quantity'), 'total' => (int) $g->sum('amount'),
        ])->sortByDesc('units')->values();

        // Lo cobrado ESTE día por estadías de OTRO día: no está arriba, pero sí entró al sistema hoy.
        $otherDays = Payment::with(['paymentMethod', 'booking.room', 'booking.customer'])
            ->where('status', 'aprobado')
            ->whereBetween('created_at', [$day->copy(), $end])
            ->whereHas('booking', fn ($q) => $q->where(fn ($w) => $w->whereNull('starts_at')->orWhereNotBetween('starts_at', [$day->copy(), $end])))
            ->when($method !== '', fn ($q) => $q->whereHas('paymentMethod', fn ($m) => $m->where('code', $method)))
            ->orderByDesc('created_at')
            ->get();

        if ($request->query('export') === 'csv') {
            $name = $day->format('Y-m-d').($method !== '' ? '-'.$method : '').($type !== 'todo' ? '-'.$type : '');

            return $type === 'productos'
                ? $this->productsCsv('productos-vendidos-'.$name, $lines)
                : $this->csv('detalle-de-ventas-'.$name, $rows->sortBy(fn ($r) => $r['start']->getTimestamp())->values());
        }

        return view('cash.detail', [
            'day' => $day,
            'prev' => $day->copy()->subDay()->format('Y-m-d'),
            'next' => $day->copy()->addDay()->format('Y-m-d'),
            'isToday' => $day->isSameDay(now(self::TZ)),
            'rows' => $rows,
            'byMethod' => $byMethod,
            'type' => $type,
            'types' => self::TYPES,
            'method' => $method,
            'methodLabel' => self::GROUPS[$method] ?? null,
            'lines' => $lines,
            'products' => $products,
            'stays' => $stays->where('counter', false)->count(),
            'counterCount' => $stays->where('counter', true)->count(),
            'staysTotal' => (int) $stays->sum('total'),
            'collectedTotal' => (int) $rows->sum('amount'),
            'otherDays' => $type === 'productos' ? collect() : $otherDays,
        ]);
    }

    /**
     * Cada producto o pack vendido: consumos pagados de las estadías del día y
     * ventas sueltas. El pago de una estadía no dice qué consumo cubre, así que
     * sus líneas llevan los medios con que se pagó esa estadía.
     */
    private function productLines(Collection $bookings, Collection $sales): Collection
    {
        $name = fn (string $text) => trim((string) preg_replace('/^\d+ x /', '', $text));
        $label = fn (?string $code) => self::GROUPS[$code] ?? (string) $code;

        $stays = $bookings->flatMap(function (Booking $b) use ($name, $label) {
            $codes = $b->payments->where('status', 'aprobado')->map(fn (Payment $p) => $p->paymentMethod?->code)->filter()->unique()->values()->all();

            return $b->paidAddons()->filter(fn (BookingAddon $a) => $a->isConsumo())->map(fn (BookingAddon $a) => [
                'start' => $b->starts_at->copy()->timezone(self::TZ), 'code' => $b->code, 'room' => $b->room->name, 'counter' => false,
                'name' => $name((string) $a->description), 'contents' => implode(', ', $a->contentLines()),
                'quantity' => max(1, (int) $a->quantity), 'amount' => (int) $a->amount,
                'codes' => $codes, 'methods' => implode(' + ', array_map($label, $codes)),
            ])->values();
        });

        $counter = $sales->flatMap(fn (CounterSale $s) => $s->items->map(fn ($item) => [
            'start' => $s->paid_at->copy()->timezone(self::TZ), 'code' => $s->code, 'room' => 'Venta suelta', 'counter' => true,
            'name' => $name((string) $item->description), 'contents' => '',
            'quantity' => (int) $item->quantity, 'amount' => (int) $item->amount,
            'codes' => array_filter([$s->paymentMethod?->code]), 'methods' => $label($s->paymentMethod?->code),
        ]));

        return collect($stays->all())->concat($counter->all())->sortByDesc(fn ($l) => $l['start']->getTimestamp())->values();
    }

    private function productsCsv(string $name, Collection $lines): StreamedResponse
    {
        return $this->download($name, ['Fecha', 'Hora', 'Venta', 'Playroom', 'Producto', 'Incluye', 'Cantidad', 'Monto', 'Medio de pago'],
            $lines->reverse()->map(fn (array $l) => [$l['start']->format('d/m/Y'), $l['start']->format('H:i'), $l['code'], $l['room'], $l['name'], $l['contents'], $l['quantity'], $l['amount'], $l['methods']]));
    }

    private function download(string $name, array $headers, Collection $lines): StreamedResponse
    {
        $safe = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;

        return response()->streamDownload(function () use ($headers, $lines, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ';');
            foreach ($lines as $line) {
                fputcsv($out, array_map($safe, $line), ';');
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function csv(string $name, Collection $rows): StreamedResponse
    {
        // «Detalle de extras» va al final: las columnas anteriores se pegan tal cual en la planilla.
        $headers = ['Fecha estadía', 'Hora ingreso', 'Reserva', 'Cliente', 'RUT / documento', 'Playroom', 'Categoría', 'Alojamiento', 'Extras', 'Total venta', 'Medio de pago', 'Monto cobrado', 'N° voucher', 'N° boleta', 'Cobrado el', 'Observación', 'Detalle de extras'];

        return $this->download($name, $headers, $rows->map(fn (array $r) => [
            $r['start']->format('d/m/Y'), $r['start']->format('H:i'), $r['code'], $r['first'] ? $r['customer'] : '', $r['first'] ? $r['doc'] : '',
            $r['room'], $r['category'], $r['first'] ? $r['lodging'] : '', $r['first'] ? $r['extras'] : '', $r['first'] ? $r['total'] : '',
            $r['method'], $r['amount'], $r['voucher'], $r['receipt'], $r['paid_at']?->format('d/m/Y H:i') ?? '',
            $r['counter'] ? 'Venta suelta (sin reserva)' : ($r['first'] && $r['no_checkin'] ? 'Sin check-in en el sistema' : ''),
            $r['first'] ? $r['products'] : '',
        ]));
    }
}
