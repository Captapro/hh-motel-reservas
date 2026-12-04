<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cotización de grupo: varias reservas retenidas para un mismo cliente que se
 * pagan juntas, por el total, con un solo link. El detalle y los precios son
 * los de sus reservas; acá no se guarda ningún monto aparte.
 */
class Quote extends Model
{
    private const CLOSED = ['CANCELADA', 'EXPIRADA', 'NO_SHOW'];

    protected $guarded = [];

    /** Indicaciones que parten escritas en toda cotización nueva; se pueden editar. Una por línea. */
    public const DEFAULT_INSTRUCTIONS = "Todos deben ser mayores de 18 años y traer su cédula de identidad.\n"
        ."Al llegar, muestren esta cotización pagada en recepción.\n"
        ."Estamos en Almirante Barroso 334, Santiago Centro, a pasos del Metro Santa Ana.\n"
        .'No tenemos estacionamiento propio; hay estacionamientos privados cerca, por calle Compañía.';

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'annulled_at' => 'datetime', 'event_at' => 'datetime', 'items' => 'array'];
    }

    public function counterSale(): BelongsTo
    {
        return $this->belongsTo(CounterSale::class);
    }

    /** Líneas libres con su monto: [{description, quantity, unit_price, amount}]. */
    public function lines(): array
    {
        return array_map(fn (array $l) => $l + ['amount' => (int) $l['quantity'] * (int) $l['unit_price']], $this->items ?? []);
    }

    public function linesTotal(): int
    {
        return (int) array_sum(array_column($this->lines(), 'amount'));
    }

    /** Evento o espacio sin Playrooms: no hay reservas que retener. */
    public function isEventOnly(): bool
    {
        return $this->bookings->isEmpty() && ! empty($this->items);
    }

    public function startsAt(): ?\Carbon\CarbonInterface
    {
        return $this->bookings->first()?->starts_at ?? $this->event_at;
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function total(): int
    {
        // Con Playrooms, las líneas libres ya van como consumos de la primera reserva.
        if ($this->isEventOnly()) {
            return $this->linesTotal();
        }

        return (int) $this->bookings->sum(fn (Booking $b) => $b->price_final + $b->addonsTotal());
    }

    public function due(): int
    {
        if ($this->isEventOnly()) {
            return $this->counter_sale_id ? 0 : $this->linesTotal();
        }

        return (int) $this->bookings->reject(fn (Booking $b) => in_array($b->booking_status, self::CLOSED, true))
            ->sum(fn (Booking $b) => $b->balanceDue());
    }

    /** pendiente | pagada | vencida (algún Playroom ya no está guardado) | anulada */
    public function state(): string
    {
        if ($this->annulled_at) {
            return 'anulada';
        }
        if ($this->isEventOnly()) {
            if ($this->counter_sale_id) {
                return $this->counterSale?->isVoided() ? 'anulada' : 'pagada';
            }

            return $this->expires_at->isFuture() ? 'pendiente' : 'vencida';
        }
        $allHeld = $this->bookings->isNotEmpty()
            && $this->bookings->every(fn (Booking $b) => ! in_array($b->booking_status, self::CLOSED, true));
        if ($allHeld && $this->due() === 0) {
            return 'pagada';
        }

        return $allHeld ? 'pendiente' : 'vencida';
    }
}
