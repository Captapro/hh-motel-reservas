<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * Venta suelta / mostrador: productos o packs vendidos sin reserva ni Playroom,
 * con su cobro en la misma venta. Suma en caja, ventas (como extras), panel del
 * contador y cruce de Mercado Pago por la hora real del cobro (paid_at).
 */
#[Fillable(['request_token', 'status', 'buyer_name', 'notes', 'total', 'amount', 'payment_method_id', 'voucher_number', 'receipt_number', 'paid_at', 'registered_by', 'voided_at', 'voided_by', 'void_reason'])]
class CounterSale extends Model
{
    public const VIGENTE = 'vigente';

    public const ANULADA = 'anulada';

    private static ?bool $ready = null;

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    /**
     * Ventas vigentes cobradas entre dos momentos, con su medio de pago. Si la
     * tabla aún no existe (antes de migrar, o en pruebas que no la crean) no
     * hay ventas sueltas: así ninguna pantalla de caja o ventas se cae por esto.
     */
    public static function paidBetween(CarbonInterface $from, CarbonInterface $to, array $with = ['paymentMethod', 'items']): Collection
    {
        if (! self::tableReady()) {
            return new Collection;
        }

        return static::with($with)->valid()->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->get();
    }

    public static function tableReady(): bool
    {
        // Solo se recuerda el "sí": si aún no existe, se vuelve a mirar la próxima vez.
        if (! self::$ready) {
            self::$ready = Schema::hasTable('counter_sales') ?: null;
        }

        return (bool) self::$ready;
    }

    /** Solo para pruebas: vuelve a revisar si existe la tabla. */
    public static function forgetTableCheck(): void
    {
        self::$ready = null;
    }

    public function scopeValid(Builder $query): Builder
    {
        return $query->where('status', self::VIGENTE);
    }

    public function isVoided(): bool
    {
        return $this->status === self::ANULADA;
    }

    /** "VS-0007": así se nombra en caja, ventas, contador y Mercado Pago. */
    public function getCodeAttribute(): string
    {
        return 'VS-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** Mismo texto que Payment::methodLabel(): débito y crédito pasan por la máquina. */
    public function methodLabel(): string
    {
        return match ($this->paymentMethod?->code) {
            'mercado_pago' => 'Mercado Pago · Online',
            'debito' => 'Mercado Pago · Máquina · Débito',
            'credito' => 'Mercado Pago · Máquina · Crédito',
            default => (string) $this->paymentMethod?->name,
        };
    }

    /** "2 x Gin & Berries, Pack 6" */
    public function itemsLabel(): string
    {
        return $this->items->pluck('description')->join(', ');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CounterSaleItem::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
