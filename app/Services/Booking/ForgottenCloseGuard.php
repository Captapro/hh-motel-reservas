<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\OperationalSetting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Estadías con check-in cuya hora de salida ya pasó y nadie cerró.
 * Pasada la tolerancia bloquean a recepción (ver EnsureStaysClosed);
 * dentro de la tolerancia solo se avisa.
 */
class ForgottenCloseGuard
{
    /** Rutas que se bloquean mientras haya cierres vencidos. */
    public const BLOCKED_ROUTES = [
        'reservations.create', 'reservations.store',
        'bookings.checkin.show', 'bookings.checkin',
        'cash.counter.index', 'cash.counter.store',
    ];

    private static bool $ready = false;

    public static function forget(): void
    {
        self::$ready = false;
    }

    /** Falso si falta la migración: sin ella nunca se bloquea nada. */
    public static function ready(): bool
    {
        // Solo se recuerda el "sí": así una migración que llega después se nota sola.
        if (self::$ready) {
            return true;
        }

        try {
            return self::$ready = Schema::hasColumn('bookings', 'close_released_at')
                && Schema::hasColumn('operational_settings', 'close_block_enabled');
        } catch (QueryException $e) {
            return false;
        }
    }

    public static function enabled(): bool
    {
        try {
            return self::ready() && OperationalSetting::current()->close_block_enabled;
        } catch (QueryException $e) {
            return false;
        }
    }

    public static function tolerance(): int
    {
        try {
            return max(0, (int) OperationalSetting::current()->close_block_tolerance_minutes);
        } catch (QueryException $e) {
            return 15;
        }
    }

    /** Estadías abiertas con la salida ya vencida desde `$minutes` minutos. */
    private static function openPast(int $minutes): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        try {
            return Booking::with(['room', 'customer'])
                ->whereNotNull('checked_in_at')
                ->whereNull('checked_out_at')
                ->whereNull('close_released_at')
                ->whereNotIn('booking_status', ['FINALIZADA', 'CANCELADA', 'EXPIRADA', 'NO_SHOW'])
                ->where('ends_at', '<=', now()->subMinutes($minutes))
                ->orderBy('ends_at')
                ->get();
        } catch (QueryException $e) {
            return collect();
        }
    }

    /** Las que ya pasaron la tolerancia: son las que bloquean. */
    public static function overdue(): Collection
    {
        return self::enabled() ? self::openPast(self::tolerance()) : collect();
    }

    /** Pasaron su hora pero siguen dentro de la tolerancia: solo aviso. */
    public static function soon(): Collection
    {
        if (! self::enabled()) {
            return collect();
        }

        return self::openPast(0)->reject(fn (Booking $b) => $b->ends_at->lte(now()->subMinutes(self::tolerance())))->values();
    }
}
