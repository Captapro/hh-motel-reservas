<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['counter_sale_id', 'product_id', 'combo_id', 'description', 'quantity', 'unit_price', 'amount', 'components', 'stock_deducted_at'])]
class CounterSaleItem extends Model
{
    protected function casts(): array
    {
        // Productos que descontó un pack: [{product_id, units}].
        return ['components' => 'array', 'stock_deducted_at' => 'datetime'];
    }

    /** Lo que salió del inventario: [product_id => unidades]. Igual que BookingAddon::stockNeeds(). */
    public function stockNeeds(): array
    {
        if ($this->product_id) {
            return [(int) $this->product_id => (int) $this->quantity];
        }
        if ($this->combo_id && $this->components) {
            return collect($this->components)->mapWithKeys(fn ($c) => [(int) $c['product_id'] => (int) $c['units']])->all();
        }

        return [];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(CounterSale::class, 'counter_sale_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class);
    }
}
