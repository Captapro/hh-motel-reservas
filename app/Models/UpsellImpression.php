<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Un upsell que recepción le mostró al cliente en el cuadro de «¿Le ofreciste algo?» y si lo
 * aceptó. Sirve para la tasa de aceptación en Analytics → Descuentos y upsells (30-nov).
 */
#[Fillable(['booking_id', 'upsell_offer_id', 'context', 'accepted', 'user_id'])]
class UpsellImpression extends Model
{
    protected function casts(): array
    {
        return ['accepted' => 'boolean'];
    }

    /**
     * Guarda lo que se mostró en el cuadro. Los IDs vienen del navegador: solo se guardan los de
     * upsells que existen, y lo aceptado siempre cuenta como mostrado.
     *
     * @param  array<int|string>  $offered
     * @param  array<int|string>  $accepted
     */
    public static function record(?int $bookingId, array $offered, array $accepted, string $context, ?int $userId): void
    {
        $accepted = collect($accepted)->map(fn ($id) => (int) $id)->filter()->unique();
        $ids = collect($offered)->map(fn ($id) => (int) $id)->filter()->concat($accepted)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        UpsellOffer::whereIn('id', $ids)->pluck('id')->each(fn (int $id) => self::create([
            'booking_id' => $bookingId,
            'upsell_offer_id' => $id,
            'context' => $context,
            'accepted' => $accepted->contains($id),
            'user_id' => $userId,
        ]));
    }
}
