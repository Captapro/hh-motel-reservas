<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['booking_id', 'product_id', 'combo_id', 'upsell_offer_id', 'description', 'quantity', 'amount', 'components', 'stock_deducted_at', 'added_by'])]
class BookingAddon extends Model
{
    protected function casts(): array
    {
        // Productos que descontó un combo: [{product_id, units}].
        return ['components' => 'array', 'stock_deducted_at' => 'datetime'];
    }

    /** Lo que hay que entregar y descontar del inventario: [product_id => unidades]. */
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

    /** Qué incluye este consumo, para que recepción sepa qué entregar: ["2 × Cerveza", "1 × Preservativo"]. */
    public function contentLines(): array
    {
        $needs = $this->stockNeeds();
        if ($this->combo_id && $needs) {
            $names = Product::whereIn('id', array_keys($needs))->pluck('name', 'id');

            return collect($needs)->map(fn ($units, $id) => $units.' × '.($names[$id] ?? 'Producto'))->values()->all();
        }

        // Combo antiguo sin detalle guardado: lo que trae hoy el combo.
        if ($this->combo_id && $this->combo) {
            return $this->combo->items->map(fn ($item) => $item->label())->all();
        }

        return [];
    }

    /**
     * Consumos escritos a mano (venta pasada, "Agregar cobro después del cierre"): no traen
     * producto, pero son bebidas o sex shop y van con los extras, no con los extras core.
     */
    private const CONSUMO_WORDS = '/cerveza|stella|agua|coca|sprite|fanta|canada dry|bebida|gatorade|jugo|\bgin\b|sangr[ií]a|pisco|vino|espumante|pack|preservativo|lubricante|vibrador|antifaz|dados|lencer[ií]a/iu';

    /** Ajustes del precio de la estadía cargados como consumo: subir de categoría, cambio de pieza, diferencias de tarifa. */
    private const LODGING_WORDS = '/^sube a\b|cambio de pieza|diferencia (de |por )?estad[ií]a|diferencia a \d+ horas?/iu';

    /** Consumo (producto, combo o escrito a mano): lo que va en «Extras». */
    public function isConsumo(): bool
    {
        return $this->product_id !== null || $this->combo_id !== null
            || preg_match(self::CONSUMO_WORDS, (string) $this->description) === 1;
    }

    /** Extra core: lo que no es consumo (hora extra, extensión, lavandería, upsells). */
    public function isCoreExtra(): bool
    {
        return ! $this->isConsumo();
    }

    /** Parte del precio de la estadía aunque se cobre como consumo (Sube a…, cambio de pieza, diferencias). */
    /** Cobro por daños o reparación: no es venta de extras (se deja fuera de extras y extras core). */
    public function isDamageCharge(): bool
    {
        return $this->product_id === null && $this->combo_id === null && preg_match('/da[ñn]os?\b|reparaci[oó]n|indemniz/iu', (string) $this->description) === 1;
    }

    public function isLodgingAdjustment(): bool
    {
        return $this->product_id === null && $this->combo_id === null
            && preg_match(self::LODGING_WORDS, (string) $this->description) === 1;
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function combo(): BelongsTo
    {
        return $this->belongsTo(Combo::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
