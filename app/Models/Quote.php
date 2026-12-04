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
        return ['expires_at' => 'datetime', 'annulled_at' => 'datetime'];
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
        return (int) $this->bookings->sum(fn (Booking $b) => $b->price_final + $b->addonsTotal());
    }

    public function due(): int
    {
        return (int) $this->bookings->reject(fn (Booking $b) => in_array($b->booking_status, self::CLOSED, true))
            ->sum(fn (Booking $b) => $b->balanceDue());
    }

    /** pendiente | pagada | vencida (algún Playroom ya no está guardado) | anulada */
    public function state(): string
    {
        if ($this->annulled_at) {
            return 'anulada';
        }
        $allHeld = $this->bookings->isNotEmpty()
            && $this->bookings->every(fn (Booking $b) => ! in_array($b->booking_status, self::CLOSED, true));
        if ($allHeld && $this->due() === 0) {
            return 'pagada';
        }

        return $allHeld ? 'pendiente' : 'vencida';
    }
}
