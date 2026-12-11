<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\OperationalSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Ingresos presenciales ya creados en el sistema que siguen sin check-in.
 * Pasado el margen (5 min por defecto) bloquean a recepción (ver
 * EnsureWalkInsCheckedIn) hasta hacer el check-in o cancelar la reserva;
 * dentro del margen solo se avisa.
 */
class PendingCheckInGuard
{
    /** Rutas que se bloquean. El check-in y el cobro de la propia reserva quedan libres. */
    public const BLOCKED_ROUTES = [
        'reservations.create', 'reservations.store',
        'cash.counter.index', 'cash.counter.store',
    ];

    /** Lo que se mira hacia atrás: una reserva olvidada de ayer sigue bloqueando. */
    private const LOOKBACK_HOURS = 12;

    private static bool $ready = false;

    public static function forget(): void
    {
        self::$ready = false;
    }

    /** Falso si falta la migración: sin ella nunca se bloquea nada. */
    public static function ready(): bool
    {
        if (self::$ready) {
            return true;
        }

        try {
            return self::$ready = Schema::hasColumn('bookings', 'checkin_released_at')
                && Schema::hasColumn('operational_settings', 'checkin_block_enabled');
        } catch (QueryException $e) {
            return false;
        }
    }

    public static function enabled(): bool
    {
        try {
            return self::ready() && OperationalSetting::current()->checkin_block_enabled;
        } catch (QueryException $e) {
            return false;
        }
    }

    public static function minutes(): int
    {
        try {
            return max(1, (int) OperationalSetting::current()->checkin_block_minutes);
        } catch (QueryException $e) {
            return 5;
        }
    }

    /** Desde cuándo cuentan las reservas: lo anterior a activar el bloqueo no bloquea. */
    public static function since()
    {
        try {
            return OperationalSetting::current()->checkin_block_since ?? now();
        } catch (QueryException $e) {
            return now();
        }
    }

    /** Presenciales confirmadas, sin check-in, creadas hace al menos `$minutes` minutos. */
    private static function pending(int $minutes): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        try {
            return Booking::with(['room', 'customer'])
                ->where('origin', 'presencial')
                ->where('booking_status', 'CONFIRMADA')
                ->whereNull('checked_in_at')
                ->whereNull('checkin_released_at')
                ->where('created_at', '>=', max(self::since(), now()->subHours(self::LOOKBACK_HOURS)))
                ->where('created_at', '<=', now()->subMinutes($minutes))
                // Una presencial agendada para más tarde no es una llegada: solo cuenta la que ya entra.
                ->where('starts_at', '<=', now()->addMinutes(15))
                ->orderBy('created_at')
                ->get();
        } catch (QueryException $e) {
            return collect();
        }
    }

    /** Las que ya pasaron el margen: son las que bloquean. */
    public static function overdue(): Collection
    {
        return self::enabled() ? self::pending(self::minutes()) : collect();
    }

    /** Dentro del margen todavía: solo aviso. */
    public static function soon(): Collection
    {
        if (! self::enabled()) {
            return collect();
        }
        $limit = now()->subMinutes(self::minutes());

        return self::pending(0)->filter(fn (Booking $b) => $b->created_at->gt($limit))->values();
    }
}
