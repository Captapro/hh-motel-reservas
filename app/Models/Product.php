<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'category', 'price', 'track_inventory', 'stock', 'low_stock_threshold', 'display_order', 'is_active'])]
class Product extends Model
{
    public function photo(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ProductPhoto::class);
    }

    /** Miniatura de la foto para el equipo (null si no tiene). Se consulta una vez por solicitud. */
    public function thumbUrl(): ?string
    {
        $versions = once(fn () => Schema::hasTable('product_photos') ? ProductPhoto::pluck('updated_at', 'product_id')->all() : []);

        return isset($versions[$this->id]) ? route('products.photo', ['product' => $this->id, 'v' => strtotime((string) $versions[$this->id])]) : null;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'track_inventory' => 'boolean',
        ];
    }

    public function isLowStock(): bool
    {
        return $this->track_inventory && $this->stock <= $this->low_stock_threshold;
    }

    public function isOutOfStock(): bool
    {
        return $this->track_inventory && $this->stock <= 0;
    }
}
