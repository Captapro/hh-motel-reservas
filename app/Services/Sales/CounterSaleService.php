<?php

namespace App\Services\Sales;

use App\Exceptions\InsufficientStockException;
use App\Models\AuditLog;
use App\Models\Combo;
use App\Models\CounterSale;
use App\Models\CounterSaleItem;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\Booking\ConsumptionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Venta suelta / mostrador: productos y packs sin reserva. El inventario baja
 * al tiro (se entrega en el momento), respetando lo ya vendido por adelantado
 * a reservas que aún no llegan (ConsumptionService::reservedUnits). Todo o
 * nada: si falta stock de algo, no se guarda nada de la venta.
 */
class CounterSaleService
{
    public function __construct(private readonly ConsumptionService $consumption) {}

    /**
     * @param  array<int, int>  $products  product_id => cantidad
     * @param  array<int, int>  $combos  combo_id => cantidad
     * @param  array<int|string, array>  $choices  combo_id => [combo_item_id => [product_id => cantidad]]
     * @param  array{request_token: string, buyer_name: ?string, notes: ?string, amount: ?int, voucher_number: ?string, receipt_number: ?string, paid_at: ?Carbon}  $data
     */
    public function create(array $products, array $combos, array $choices, PaymentMethod $method, array $data, ?int $userId): CounterSale
    {
        return DB::transaction(function () use ($products, $combos, $choices, $method, $data, $userId) {
            $lines = [];
            $needs = [];
            $add = function (array $lineNeeds) use (&$needs) {
                foreach ($lineNeeds as $productId => $units) {
                    $needs[$productId] = ($needs[$productId] ?? 0) + $units;
                }
            };

            foreach ($combos as $comboId => $qty) {
                $combo = Combo::where('is_active', true)->findOrFail($comboId);
                [$comboNeeds, $picked] = $this->consumption->comboNeeds($combo, $qty, (array) ($choices[$comboId] ?? []));
                $add($comboNeeds);
                $lines[] = ['combo' => $combo, 'qty' => $qty, 'needs' => $comboNeeds, 'picked' => $picked];
            }
            foreach ($products as $productId => $qty) {
                $product = Product::where('is_active', true)->findOrFail($productId);
                $add([$product->id => $qty]);
                $lines[] = ['product' => $product, 'qty' => $qty];
            }

            // Bloqueo en orden estable (por id): dos ventas que comparten un
            // producto se esperan una a la otra en vez de trabarse.
            ksort($needs);
            $locked = [];
            foreach ($needs as $productId => $needed) {
                $product = Product::lockForUpdate()->findOrFail($productId);
                $locked[$productId] = $product;
                if (! $product->track_inventory) {
                    continue;
                }
                $free = $product->stock - $this->consumption->reservedUnits($product->id);
                if ($free < $needed && empty($data['delivered'])) {
                    $available = match (true) {
                        $free <= 0 => 'no queda stock',
                        $free === 1 => 'solo queda 1 unidad',
                        default => "solo quedan {$free} unidades",
                    };
                    throw new InsufficientStockException("{$product->name}: {$available}, se necesitan {$needed}.");
                }
            }
            // Con «ya se entregó» se descuenta lo que haya, sin dejar el stock negativo.
            $short = [];
            foreach ($needs as $productId => $needed) {
                if (! $locked[$productId]->track_inventory) {
                    continue;
                }
                $take = min($needed, max(0, (int) $locked[$productId]->stock));
                if ($take > 0) {
                    $locked[$productId]->decrement('stock', $take);
                }
                if ($take < $needed) {
                    $short[$productId] = $needed - $take;
                }
            }

            $total = 0;
            $items = [];
            foreach ($lines as $line) {
                if (isset($line['combo'])) {
                    $combo = $line['combo'];
                    $description = ($line['qty'] > 1 ? "{$line['qty']} x " : '').$combo->name;
                    if ($line['picked']) {
                        $description .= ' ('.collect($line['picked'])->map(fn ($count, $id) => $count.' '.$locked[$id]->name)->join(', ').')';
                    }
                    $items[] = [
                        'combo_id' => $combo->id, 'description' => $description, 'quantity' => $line['qty'],
                        'unit_price' => (int) $combo->price, 'amount' => (int) $combo->price * $line['qty'],
                        'components' => collect($line['needs'])->map(fn ($units, $id) => ['product_id' => $id, 'units' => $units])->values()->all(),
                    ];
                } else {
                    $product = $line['product'];
                    $items[] = [
                        'product_id' => $product->id, 'description' => ($line['qty'] > 1 ? "{$line['qty']} x " : '').$product->name,
                        'quantity' => $line['qty'], 'unit_price' => (int) $product->price, 'amount' => (int) $product->price * $line['qty'],
                    ];
                }
                $total += end($items)['amount'];
            }

            // Cobrar distinto al precio de lista: nunca más, y menos solo con
            // la explicación escrita (ej. descuento autorizado). Al lanzar
            // aquí se deshace todo, también el descuento de inventario.
            $amount = $data['amount'] ?? $total;
            if ($amount > $total) {
                throw ValidationException::withMessages(['amount' => 'El monto cobrado no puede ser mayor que el total de la venta ($'.number_format($total, 0, ',', '.').').']);
            }
            if ($amount < $total && blank($data['notes'] ?? null)) {
                throw ValidationException::withMessages(['amount' => 'Cobraste menos que el total ($'.number_format($total, 0, ',', '.').'): escribe en la nota por qué (ej. descuento autorizado).']);
            }

            $sale = CounterSale::create([
                'request_token' => $data['request_token'],
                'status' => CounterSale::VIGENTE,
                'buyer_name' => $data['buyer_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'total' => $total,
                'amount' => $amount,
                'payment_method_id' => $method->id,
                'voucher_number' => $data['voucher_number'] ?? null,
                'receipt_number' => $data['receipt_number'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'registered_by' => $userId,
            ]);
            foreach ($items as $item) {
                $sale->items()->create($item + ['stock_deducted_at' => now()]);
            }
            if ($short) {
                AuditLog::record($userId, 'venta_suelta.sin_stock', 'CounterSale', $sale->id, null, ['faltante' => $short, 'motivo' => $data['notes']]);
            }

            AuditLog::record($userId, 'venta_suelta.crear', 'CounterSale', $sale->id, null, $sale->load('items')->toArray());

            return $sale;
        });
    }

    /** Anular (con motivo): devuelve al inventario lo que salió. */
    public function void(CounterSale $sale, string $reason, ?int $userId): CounterSale
    {
        return DB::transaction(function () use ($sale, $reason, $userId) {
            $sale = CounterSale::with('items')->lockForUpdate()->findOrFail($sale->id);
            if ($sale->isVoided()) {
                return $sale;
            }

            // Lo que nunca se descontó (venta sin stock) no puede «volver» al anular.
            $short = AuditLog::where('action', 'venta_suelta.sin_stock')->where('entity_type', 'CounterSale')->where('entity_id', $sale->id)->first()?->new_value['faltante'] ?? [];

            $back = [];
            foreach ($sale->items->whereNotNull('stock_deducted_at') as $item) {
                /** @var CounterSaleItem $item */
                foreach ($item->stockNeeds() as $productId => $units) {
                    $back[$productId] = ($back[$productId] ?? 0) + $units;
                }
            }
            foreach ($short as $productId => $units) {
                if (isset($back[$productId])) {
                    $back[$productId] = max(0, $back[$productId] - $units);
                }
            }
            ksort($back);
            foreach ($back as $productId => $units) {
                $product = Product::lockForUpdate()->find($productId);
                if ($product?->track_inventory) {
                    $product->increment('stock', $units);
                }
            }

            $before = $sale->only(['status', 'amount', 'payment_method_id', 'voucher_number', 'receipt_number']);
            $sale->items()->update(['stock_deducted_at' => null]);
            $sale->update(['status' => CounterSale::ANULADA, 'voided_at' => now(), 'voided_by' => $userId, 'void_reason' => $reason]);
            AuditLog::record($userId, 'venta_suelta.anular', 'CounterSale', $sale->id, $before, ['status' => CounterSale::ANULADA, 'motivo' => $reason, 'devuelto_al_inventario' => $back]);

            return $sale;
        });
    }
}
