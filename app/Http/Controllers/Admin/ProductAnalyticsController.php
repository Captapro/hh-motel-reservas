<?php

namespace App\Http\Controllers\Admin;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\CounterSale;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Analytics › Productos: cada venta de productos y packs (en reservas y en mostrador) con
 * la hora en que se ingresó, cuáles se venden más, cuántas estadías compran algo y los
 * movimientos de inventario. Las planillas antiguas no detallan productos: solo el sistema.
 */
class ProductAnalyticsController extends AnalyticsController
{
    private const TZ = 'America/Santiago';

    public function show(Request $request): View|StreamedResponse
    {
        [$start, $end, $preset] = $this->resolveRange($request);
        [$prevStart, $prevEnd] = $this->previousRange($start, $end, $preset);

        $lines = $this->lines($start, $end);
        if ($request->query('export') === 'csv') {
            return $this->csv($lines, $start, $end);
        }
        $previous = $this->lines($prevStart, $prevEnd)->where('paid', true);
        $sold = $lines->where('paid', true);

        $stays = $this->stays($start, $end);
        $prevStays = $this->stays($prevStart, $prevEnd);
        $acceptance = fn (Collection $c) => $c->count() ? (int) round($c->filter(fn (array $s) => $s['names']->isNotEmpty())->count() / $c->count() * 100) : 0;
        $buyers = $stays->filter(fn (array $s) => $s['names']->isNotEmpty());

        // Lo más vendido tal como se vende (producto suelto o pack).
        $prevUnits = $previous->groupBy('name')->map(fn (Collection $g) => (int) $g->sum('units'));
        $ranking = $sold->groupBy('name')->map(fn (Collection $g, string $name) => [
            'name' => $name,
            'type' => $g->first()['type'],
            'units' => (int) $g->sum('units'),
            'value' => (int) $g->sum('amount'),
            'prev' => (int) $prevUnits->get($name, 0),
            'stays' => $stays->filter(fn (array $s) => $s['names']->contains($name))->count(),
        ])->sortBy([['units', 'desc'], ['value', 'desc']])->values();

        // Favoritos: unidades que salen de bodega, sueltas o dentro de un pack.
        $out = [];
        foreach ($sold as $line) {
            foreach ($line['needs'] as $productId => $units) {
                $out[$productId]['alone'] = ($out[$productId]['alone'] ?? 0) + ($line['type'] === 'Producto' ? $units : 0);
                $out[$productId]['packs'] = ($out[$productId]['packs'] ?? 0) + ($line['type'] === 'Pack' ? $units : 0);
            }
        }
        $products = Product::orderBy('name')->get();
        $favorites = $products->filter(fn (Product $p) => isset($out[$p->id]))->map(fn (Product $p) => [
            'name' => $p->name,
            'alone' => $out[$p->id]['alone'],
            'packs' => $out[$p->id]['packs'],
            'units' => $out[$p->id]['alone'] + $out[$p->id]['packs'],
            'stock' => $p->track_inventory ? (int) $p->stock : null,
            'low' => $p->isLowStock(),
        ])->sortByDesc('units')->values();

        return view('admin.analytics.products', [
            'preset' => $preset,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'rangeLabel' => $this->rangeLabel($start, $end),
            'revenue' => (int) $sold->sum('amount'),
            'prevRevenue' => (int) $previous->sum('amount'),
            'units' => (int) $sold->sum('units'),
            'prevUnitsTotal' => (int) $previous->sum('units'),
            'stays' => $stays->count(),
            'buyers' => $buyers->count(),
            'acceptance' => $acceptance($stays),
            'prevAcceptance' => $prevStays->count() ? $acceptance($prevStays) : null,
            'perBuyer' => $buyers->count() ? (int) round($buyers->sum('value') / $buyers->count()) : 0,
            'unpaid' => (int) $lines->where('paid', false)->sum('amount'),
            'ranking' => $ranking,
            'favorites' => $favorites,
            'unsold' => $products->filter(fn (Product $p) => $p->is_active && ! isset($out[$p->id]))->values(),
            'channels' => $sold->groupBy('channel')->map(fn (Collection $g) => ['units' => (int) $g->sum('units'), 'value' => (int) $g->sum('amount')])->sortByDesc('value'),
            'byHour' => collect(range(0, 23))->mapWithKeys(fn (int $h) => [$h => (int) $sold->filter(fn (array $l) => $l['at']->hour === $h)->sum('units')]),
            'byWeekday' => collect(['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'])
                ->mapWithKeys(fn (string $d, int $i) => [$d => (int) $sold->filter(fn (array $l) => $l['at']->dayOfWeekIso === $i + 1)->sum('units')]),
            'lines' => $lines,
            'movements' => $this->movements($start, $end, $products),
        ]);
    }

    /** Cada producto o pack ingresado en el rango, por la hora en que se anotó (o se cobró en mostrador). */
    private function lines(Carbon $start, Carbon $end): Collection
    {
        $addons = BookingAddon::with(['product', 'combo', 'addedBy', 'booking.room', 'booking.payments', 'booking.addons'])
            ->whereBetween('created_at', [$start->copy(), $end->copy()])
            ->whereHas('booking', fn ($q) => $q->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA']))
            ->get()
            ->filter(fn (BookingAddon $a) => $this->isProduct($a));

        $paidIds = $addons->pluck('booking')->unique('id')
            ->flatMap(fn (Booking $b) => $b->paidAddons()->pluck('id'))->flip();

        $lines = $addons->map(function (BookingAddon $a) use ($paidIds) {
            $at = $a->created_at->copy()->timezone(self::TZ);
            $checkedIn = $a->booking->checked_in_at;

            return $this->describe($a) + [
                'at' => $at,
                'amount' => (int) $a->amount,
                'needs' => $a->stockNeeds(),
                'code' => $a->booking->code,
                'url' => route('reservations.show', $a->booking->code),
                'room' => $a->booking->room?->name,
                'who' => $a->addedBy?->name,
                'paid' => $paidIds->has($a->id),
                'channel' => match (true) {
                    $a->added_by === null => 'El cliente, al reservar en línea',
                    $checkedIn === null || $a->created_at->lt($checkedIn) => 'Recepción, antes del check-in',
                    default => 'Recepción, durante la estadía',
                },
            ];
        });

        $counter = CounterSale::paidBetween($start, $end, ['items.product', 'items.combo', 'registeredBy'])
            ->flatMap(function (CounterSale $sale) {
                // Si se cobró menos que la lista (descuento), se reparte entre las líneas.
                $factor = $sale->total > 0 ? $sale->amount / $sale->total : 1;

                return $sale->items->map(fn ($item) => $this->describe($item) + [
                    'at' => $sale->paid_at->copy()->timezone(self::TZ),
                    'amount' => (int) round($item->amount * $factor),
                    'needs' => $item->stockNeeds(),
                    'code' => $sale->code,
                    'url' => route('cash.counter.index', ['dia' => $sale->paid_at->copy()->timezone(self::TZ)->toDateString()]).'#'.$sale->code,
                    'room' => null,
                    'who' => $sale->registeredBy?->name,
                    'paid' => true,
                    'channel' => 'Venta suelta (mostrador)',
                ]);
            });

        return collect($lines->values()->all())->concat($counter->values()->all())->sortByDesc('at')->values();
    }

    private function isProduct(BookingAddon $addon): bool
    {
        return $addon->isConsumo() && ! $addon->isLodgingAdjustment() && ! $addon->isDamageCharge();
    }

    /** @return array{name: string, type: string, units: int} */
    private function describe(object $line): array
    {
        $text = trim((string) $line->description);
        $units = max(1, (int) $line->quantity);
        if ($line->product_id) {
            return ['name' => $line->product?->name ?? $text, 'type' => 'Producto', 'units' => $units];
        }
        if ($line->combo_id) {
            return ['name' => $line->combo?->name ?? $text, 'type' => 'Pack', 'units' => $units];
        }
        // Escrito a mano: "2 x Stella" son dos unidades de "Stella".
        if (preg_match('/^(\d+)\s*x\s+(.+)$/iu', $text, $m)) {
            return ['name' => $m[2], 'type' => 'Escrito a mano', 'units' => (int) $m[1]];
        }

        return ['name' => $text, 'type' => 'Escrito a mano', 'units' => $units];
    }

    /** Estadías pagadas que empiezan en el rango, con lo que compró cada una. */
    private function stays(Carbon $start, Carbon $end): Collection
    {
        return Booking::with(['addons.product', 'addons.combo', 'payments'])
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA'])
            ->whereBetween('starts_at', [$start->copy(), $end->copy()->min(now())])
            ->get()
            ->filter(fn (Booking $b) => $b->isPaidSale())
            ->map(function (Booking $b) {
                $bought = $b->paidAddons()->filter(fn (BookingAddon $a) => $this->isProduct($a));

                return ['names' => $bought->map(fn (BookingAddon $a) => $this->describe($a)['name'])->unique()->values(), 'value' => (int) $bought->sum('amount')];
            })->values();
    }

    /** Ingresos, ajustes y cuadres de inventario, desde la bitácora. */
    private function movements(Carbon $start, Carbon $end, Collection $products): Collection
    {
        $logs = AuditLog::whereIn('action', ['producto.stock_ajustar', 'producto.cuadre_turno', 'producto.crear', 'producto.editar'])
            ->whereBetween('created_at', [$start->copy(), $end->copy()])
            ->latest('created_at')->latest('id')->get();
        $users = User::whereIn('id', $logs->pluck('user_id')->filter()->unique())->pluck('name', 'id');
        $names = $products->pluck('name', 'id');

        return $logs->map(function (AuditLog $log) use ($users, $names) {
            $new = (array) $log->new_value;
            $before = (int) (((array) $log->old_value)['stock'] ?? 0);
            if (! array_key_exists('stock', $new)) {
                return null;
            }
            $after = (int) $new['stock'];

            return $after === $before ? null : [
                'at' => $log->created_at->copy()->timezone(self::TZ),
                'product' => $names[$log->entity_id] ?? ($new['name'] ?? 'Producto eliminado'),
                'kind' => match ($log->action) {
                    'producto.cuadre_turno' => 'Cuadre de turno',
                    'producto.crear' => 'Producto nuevo',
                    default => $after > $before ? 'Ingreso' : 'Rebaja manual',
                },
                'delta' => $after - $before,
                'after' => $after,
                'who' => $users[$log->user_id] ?? null,
                'reason' => $new['reason'] ?? null,
            ];
        })->filter()->values();
    }

    private function csv(Collection $lines, Carbon $start, Carbon $end): StreamedResponse
    {
        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Fecha', 'Hora', 'Producto o pack', 'Tipo', 'Unidades', 'Monto', 'Reserva o venta', 'Playroom', 'Cómo se vendió', 'Ingresado por', 'Pago']);
            foreach ($lines as $l) {
                // Un texto que empieza con "=" no debe ejecutarse como fórmula en Excel.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, [
                    $l['at']->format('d-m-Y'), $l['at']->format('H:i'), $l['name'], $l['type'], $l['units'], $l['amount'],
                    $l['code'], $l['room'], $l['channel'], $l['who'], $l['paid'] ? 'Pagado' : 'Por cobrar',
                ]));
            }
            fclose($out);
        }, 'productos_hh_motel_'.$start->format('Y-m-d').'_a_'.$end->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
