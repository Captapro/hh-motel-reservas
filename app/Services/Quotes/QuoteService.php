<?php

namespace App\Services\Quotes;

use App\Exceptions\RoomNotAvailableException;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\OperationalSetting;
use App\Models\Quote;
use App\Models\Room;
use App\Services\Booking\AvailabilityChecker;
use App\Services\Booking\BookingService;
use App\Services\Booking\ConsumptionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuoteService
{
    public function __construct(private BookingService $bookings, private AvailabilityChecker $availability, private ConsumptionService $consumption) {}

    /** ¿Se puede ofrecer este Playroom para ese horario? */
    public function isFree(Room $room, Carbon $startsAt, int $durationMinutes): bool
    {
        return $this->unavailableReason($room, $startsAt, $durationMinutes) === null;
    }

    /** Por qué no se puede ofrecer, en palabras para quien cotiza; null si está libre. */
    public function unavailableReason(Room $room, Carbon $startsAt, int $durationMinutes): ?string
    {
        return match (true) {
            ! $room->category->is_active => 'categoría apagada',
            ! $room->isBookableAt($startsAt) => $room->operational_status === 'aseo' ? 'en aseo' : 'fuera de servicio',
            ! $room->isFloorWingEnabled(OperationalSetting::current()) => 'ala apagada en el tablero',
            ! $this->availability->isAvailable($room, $startsAt, $startsAt->copy()->addMinutes($durationMinutes)) => 'ocupado o reservado en ese horario',
            default => null,
        };
    }

    /**
     * Retiene todos los Playrooms o ninguno.
     *
     * @param  array<int, int>  $guestsByRoom  id del Playroom => personas
     */
    public function create(Customer $customer, Carbon $startsAt, int $durationMinutes, array $guestsByRoom, int $holdHours, ?string $notes, int $userId, ?string $instructions = null, array $items = [], ?string $couponCode = null, ?string $internalNotes = null, ?Quote $reuse = null): Quote
    {
        Booking::releaseExpired();
        $rooms = Room::with('category')->whereIn('id', array_keys($guestsByRoom))->get()->sortBy('name');
        // Se revisan todos antes de crear el primero, para decir de una cuál falla.
        foreach ($rooms as $room) {
            if (! $this->isFree($room, $startsAt, $durationMinutes)) {
                throw new RoomNotAvailableException("El Playroom {$room->name} no está disponible en ese horario.");
            }
        }

        return DB::transaction(function () use ($customer, $startsAt, $durationMinutes, $guestsByRoom, $holdHours, $notes, $userId, $rooms, $instructions, $items, $couponCode, $internalNotes, $reuse) {
            // La retención nunca pasa de la hora de llegada.
            $expiresAt = now()->addHours($holdHours)->min($startsAt->copy());
            $fields = [
                'customer_id' => $customer->id, 'created_by' => $userId,
                'notes' => $notes, 'internal_notes' => $internalNotes, 'instructions' => $instructions, 'expires_at' => $expiresAt,
                'items' => $items ?: null, 'event_at' => $startsAt, 'event_minutes' => $durationMinutes,
            ];
            if ($reuse) {
                // Modificar una cotización: mismo código y mismo link. Las reservas viejas (canceladas) se sueltan, no se borran.
                $quote = Quote::whereKey($reuse->id)->lockForUpdate()->firstOrFail();
                if (! $quote->annulled_at || $quote->counter_sale_id) {
                    throw new \RuntimeException('Esa cotización ya no se puede modificar.');
                }
                Booking::where('quote_id', $quote->id)->update(['quote_id' => null]);
                $quote->update($fields + ['annulled_at' => null]);
                AuditLog::record($userId, 'cotizacion.modificar', 'Quote', $quote->id, null, ['code' => $quote->code]);
            } else {
                $quote = Quote::create($fields + ['token' => Str::random(40)]);
                $quote->update(['code' => 'COT-'.str_pad((string) $quote->id, 4, '0', STR_PAD_LEFT)]);
            }

            foreach ($rooms as $room) {
                $booking = $this->bookings->create([
                    'room' => $room,
                    'customer' => $customer,
                    'starts_at' => $startsAt->copy(),
                    'duration_minutes' => $durationMinutes,
                    'guests_count' => (int) $guestsByRoom[$room->id],
                    'coupon_code' => $couponCode,
                    'deposit_amount' => 0,
                    'hold_minutes' => $holdHours * 60,
                    'created_by' => $userId,
                    'verified_by' => null,
                    'notes' => 'Cotización '.$quote->code,
                ]);
                $booking->forceFill(['quote_id' => $quote->id, 'expires_at' => $expiresAt])->save();
            }
            // Con Playrooms, cada línea libre se cobra como consumo de la primera reserva
            // (así suma sola en caja, ventas y cruce con Mercado Pago).
            if ($items && $rooms->isNotEmpty()) {
                $first = Booking::where('quote_id', $quote->id)->orderBy('id')->firstOrFail();
                foreach ($items as $item) {
                    $label = ($item['quantity'] > 1 ? $item['quantity'].' x ' : '').$item['description'];
                    $this->consumption->addCustom($first->fresh(), $label, $item['quantity'] * $item['unit_price'], $userId);
                }
            }
            AuditLog::record($userId, 'cotizacion.crear', 'Quote', $quote->id, null,
                ['code' => $quote->code, 'playrooms' => $rooms->pluck('name')->values()->all(), 'coupon' => $couponCode]);

            return $quote->load('bookings.room.category', 'bookings.addons', 'bookings.payments', 'customer');
        });
    }

    /** Libera los Playrooms de una cotización que no se ha pagado. */
    public function annul(Quote $quote, int $userId): bool
    {
        return DB::transaction(function () use ($quote, $userId) {
            $bookings = Booking::where('quote_id', $quote->id)->lockForUpdate()->get();
            if ($quote->annulled_at || $quote->counter_sale_id || $bookings->contains(fn (Booking $b) => $b->paidAmount() > 0)) {
                return false;
            }
            foreach ($bookings->whereIn('booking_status', ['PENDIENTE_PAGO', 'CONFIRMADA']) as $booking) {
                if ($booking->checked_in_at) {
                    return false;
                }
                $old = $booking->only(['booking_status']);
                $booking->update(['booking_status' => 'CANCELADA', 'notes' => trim($booking->notes."\n".'Cotización '.$quote->code.' anulada.')]);
                AuditLog::record($userId, 'reserva.cancelar', 'Booking', $booking->id, $old, ['booking_status' => 'CANCELADA']);
            }
            $quote->update(['annulled_at' => now()]);
            AuditLog::record($userId, 'cotizacion.anular', 'Quote', $quote->id, null, ['code' => $quote->code]);

            return true;
        });
    }
}
