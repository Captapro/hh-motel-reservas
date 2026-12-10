<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Código de saldo a favor de un cliente que canceló una reserva pagada. El
 * dinero sigue en la reserva cancelada hasta que el código se usa: entonces
 * ese pago se traslada a la reserva nueva (ver StoreCreditService).
 */
#[Fillable(['code', 'customer_id', 'source_booking_id', 'amount', 'balance', 'expires_at', 'status', 'created_by', 'voided_by', 'void_reason'])]
class StoreCredit extends Model
{
    public const VALID_DAYS = 30;

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public static function generateCode(): string
    {
        // Sin 0/O ni 1/I/L para dictarlo por teléfono sin confusiones.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = 'SF-'.collect(range(1, 6))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->implode('');
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** El código tal como lo escribe el cliente: sin espacios y en mayúsculas, con o sin "SF-". */
    public static function findByCode(?string $input): ?self
    {
        $code = strtoupper(preg_replace('/\s+/', '', (string) $input));
        if ($code === '') {
            return null;
        }
        if (! str_starts_with($code, 'SF-') && Str::length($code) === 6) {
            $code = 'SF-'.$code;
        }

        return str_starts_with($code, 'SF-') ? self::where('code', $code)->first() : null;
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->status === 'activo' && ! $this->isExpired() && $this->balance > 0;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === 'anulado' => 'Anulado',
            $this->balance <= 0 => 'Usado completo',
            $this->isExpired() => 'Vencido',
            default => 'Vigente',
        };
    }

    /** Por qué no se puede usar, en palabras para el cliente o recepción. */
    public function unusableReason(): ?string
    {
        return match (true) {
            $this->status === 'anulado' => 'Ese código de saldo a favor fue anulado.',
            $this->balance <= 0 => 'Ese código de saldo a favor ya se usó completo.',
            $this->isExpired() => 'Ese código de saldo a favor venció el '.$this->expires_at->timezone('America/Santiago')->format('d/m/Y').'.',
            default => null,
        };
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function sourceBooking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'source_booking_id');
    }

    public function uses(): HasMany
    {
        return $this->hasMany(StoreCreditUse::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
