<?php

namespace App\Http\Controllers\Admin;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\BookingAddon;
use App\Models\Combo;
use App\Models\CounterSale;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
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

        $catalog = Product::orderBy('name')->get();
        $lines = $this->withPieces($this->lines($start, $end), $catalog);
        if ($request->query('export') === 'csv') {
            return $this->csv($lines, $start, $end);
        }
        $previous = $this->withPieces($this->lines($prevStart, $prevEnd), $catalog)->where('paid', true);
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

        // Favoritos: unidades que salen de bodega, sueltas, dentro de un pack o anotadas a mano.
        $out = [];
        foreach ($sold as $line) {
            foreach ($line['needs'] + $line['typed'] as $productId => $units) {
                $out[$productId]['alone'] = ($out[$productId]['alone'] ?? 0) + ($line['type'] === 'Pack' ? 0 : $units);
                $out[$productId]['packs'] = ($out[$productId]['packs'] ?? 0) + ($line['type'] === 'Pack' ? $units : 0);
            }
        }
        $favorites = $catalog->filter(fn (Product $p) => isset($out[$p->id]) && ! $this->isService($p))->map(fn (Product $p) => [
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
            'units' => (int) $sold->sum('pieces'),
            'prevUnitsTotal' => (int) $previous->sum('pieces'),
            'sales' => (int) $sold->sum('units'),
            'unidentified' => (int) $sold->sum('unknown'),
            'stays' => $stays->count(),
            'buyers' => $buyers->count(),
            'acceptance' => $acceptance($stays),
            'prevAcceptance' => $prevStays->count() ? $acceptance($prevStays) : null,
            'perBuyer' => $buyers->count() ? (int) round($buyers->sum('value') / $buyers->count()) : 0,
            'unpaid' => (int) $lines->where('paid', false)->sum('amount'),
            'ranking' => $ranking,
            'favorites' => $favorites,
            'unsold' => $catalog->filter(fn (Product $p) => $p->is_active && ! isset($out[$p->id]))->values(),
            'channels' => $sold->groupBy('channel')->map(fn (Collection $g) => ['units' => (int) $g->sum('pieces'), 'value' => (int) $g->sum('amount')])->sortByDesc('value'),
            'byHour' => collect(range(0, 23))->mapWithKeys(fn (int $h) => [$h => (int) $sold->filter(fn (array $l) => $l['at']->hour === $h)->sum('pieces')]),
            'byWeekday' => collect(['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'])
                ->mapWithKeys(fn (string $d, int $i) => [$d => (int) $sold->filter(fn (array $l) => $l['at']->dayOfWeekIso === $i + 1)->sum('pieces')]),
            'lines' => $lines,
            'movements' => $this->movements($start, $end, $catalog),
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

    /**
     * Cuántas unidades salen de verdad en cada línea: un pack trae varios productos y una
     * anotación a mano puede decir "3 Cerveza Stella + vibrador". 'typed' son las escritas a
     * mano que se reconocen en el catálogo y 'unknown' las que no (igual cuentan en el total).
     */
    private function withPieces(Collection $lines, Collection $catalog): Collection
    {
        $services = $catalog->filter(fn (Product $p) => $this->isService($p))->pluck('id')->flip();
        $combos = Combo::with('items')->get()->keyBy(fn (Combo $c) => $this->plain($c->name));

        return $lines->map(function (array $line) use ($catalog, $combos, $services) {
            $line['needs'] = array_diff_key($line['needs'], $services->all());
            $typed = [];
            $unknown = 0;

            if ($line['type'] === 'Escrito a mano') {
                // El texto original, sin la cantidad que ya se separó en el nombre.
                $text = $line['text'];
                if ($combo = $combos->get($this->plain($text))) {
                    foreach ($combo->items as $item) {
                        if ($item->product_id) {
                            $typed[$item->product_id] = ($typed[$item->product_id] ?? 0) + $item->quantity * $line['units'];
                        } else {
                            $unknown += $item->quantity * $line['units'];
                        }
                    }
                } else {
                    foreach (preg_split('/\s+\+\s+/u', $text) as $part) {
                        // Goloso y horas extra son extras core, no productos.
                        if (preg_match('/^(goloso|hora (extra|adicional)|lavander)/iu', $part)) {
                            continue;
                        }
                        $count = preg_match('/^(\d+)\s*(?:x\s+)?(.+)$/iu', $part, $m) ? (int) $m[1] : max(1, (int) $line['quantity']);
                        $product = $this->match($m[2] ?? $part, $catalog);
                        if ($product) {
                            $typed[$product->id] = ($typed[$product->id] ?? 0) + $count;
                        } else {
                            $unknown += $count;
                        }
                    }
                }
            } elseif ($line['type'] === 'Pack' && ! $line['needs']) {
                // Pack sin detalle guardado: se cuenta lo vendido, no queda en cero.
                $unknown = $line['units'];
            }

            return ['typed' => $typed, 'unknown' => $unknown, 'pieces' => array_sum($line['needs']) + array_sum($typed) + $unknown] + $line;
        });
    }

    /** El producto del catálogo que nombra un texto, solo si no hay duda de cuál es. */
    private function match(string $text, Collection $catalog): ?Product
    {
        $wanted = $this->plain($text);
        $exact = $catalog->first(fn (Product $p) => $this->plain($p->name) === $wanted);
        if ($exact) {
            return $exact;
        }
        $starts = $catalog->filter(fn (Product $p) => str_starts_with($this->plain($p->name), $wanted.' '));

        return $starts->count() === 1 ? $starts->first() : null;
    }

    private function plain(string $text): string
    {
        return Str::of($text)->ascii()->lower()->squish()->value();
    }

    /** "Servicio a la habitación" está en el catálogo, pero no es algo que salga de bodega. */
    private function isService(Product $product): bool
    {
        return str_starts_with($this->plain($product->name), 'servicio');
    }

    private function isProduct(BookingAddon $addon): bool
    {
        return $addon->isConsumo() && ! $addon->isLodgingAdjustment() && ! $addon->isDamageCharge();
    }

    /** @return array{name: string, type: string, units: int, text: string, quantity: int} */
    private function describe(object $line): array
    {
        $text = trim((string) $line->description);
        $units = max(1, (int) $line->quantity);
        $raw = ['text' => $text, 'quantity' => (int) $line->quantity];
        if ($line->product_id) {
            return ['name' => $line->product?->name ?? $text, 'type' => 'Producto', 'units' => $units] + $raw;
        }
        if ($line->combo_id) {
            return ['name' => $line->combo?->name ?? $text, 'type' => 'Pack', 'units' => $units] + $raw;
        }
        // Escrito a mano: "2 x Stella" son dos unidades de "Stella".
        if (preg_match('/^(\d+)\s*x\s+(.+)$/iu', $text, $m)) {
            return ['name' => $m[2], 'type' => 'Escrito a mano', 'units' => (int) $m[1]] + $raw;
        }

        return ['name' => $text, 'type' => 'Escrito a mano', 'units' => $units] + $raw;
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
            fputcsv($out, ['Fecha', 'Hora', 'Producto o pack', 'Tipo', 'Vendidos', 'Unidades que salen', 'Monto', 'Reserva o venta', 'Playroom', 'Cómo se vendió', 'Ingresado por', 'Pago']);
            foreach ($lines as $l) {
                // Un texto que empieza con "=" no debe ejecutarse como fórmula en Excel.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, [
                    $l['at']->format('d-m-Y'), $l['at']->format('H:i'), $l['name'], $l['type'], $l['units'], $l['pieces'], $l['amount'],
                    $l['code'], $l['room'], $l['channel'], $l['who'], $l['paid'] ? 'Pagado' : 'Por cobrar',
                ]));
            }
            fclose($out);
        }, 'productos_hh_motel_'.$start->format('Y-m-d').'_a_'.$end->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
