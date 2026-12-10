<?php

namespace App\Services\Booking;

use App\Models\AuditLog;
use App\Models\OperationalSetting;
use App\Models\ShiftCloseTime;
use App\Models\StaffShiftLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Cierra solo los turnos abiertos cuando llega la hora de cierre del panel
 * «Cierre de turnos»: cada turno se cierra en la primera hora de cierre que
 * viene después de que empezó, y queda registrado con esa hora exacta (no con
 * la hora en que corrió el barrido). Sin horas cargadas no hace nada.
 * Recepción tiene 30 minutos de margen para entregar su turno, y mientras está
 * en la pantalla de entrega (cuadrando) no se le cierra, hasta un tope.
 */
class ShiftAutoCloser
{
    private const TZ = 'America/Santiago';

    /** Recepción tiene este margen después de la hora de cierre para entregar (cuadrar) su turno. */
    public const GRACE_MINUTES = 30;

    /** Desde cuánto antes de la hora de cierre se le avisa en pantalla. */
    public const WARN_BEFORE_MINUTES = 15;

    /** Si la pantalla de entrega dio señal en estos minutos, está cuadrando: no se le cierra. */
    public const DELIVERING_WINDOW_MINUTES = 3;

    /** Tope: aunque siga cuadrando, pasado esto después de la hora de cierre se cierra igual. */
    public const MAX_EXTRA_MINUTES = 120;

    /** La pantalla de «Entregar turno» avisa que está abierta (al cargar y cada minuto). */
    public static function markDelivering(StaffShiftLog $log): void
    {
        Cache::put('shift.delivering.'.$log->id, now()->timestamp, 3600);
    }

    public static function isDelivering(StaffShiftLog $log): bool
    {
        $at = (int) Cache::get('shift.delivering.'.$log->id, 0);

        return $at >= now()->subMinutes(self::DELIVERING_WINDOW_MINUTES)->timestamp;
    }

    /**
     * Para el aviso en pantalla de recepción: a qué hora cierra su turno y hasta cuándo tiene
     * para entregarlo, solo cuando ya está cerca (o pasada) la hora. Null si no corresponde.
     *
     * @return array{at: Carbon, deadline: Carbon, passed: bool}|null
     */
    public static function closingNotice(StaffShiftLog $log, ?Carbon $now = null): ?array
    {
        if (! self::enabled() || ! $log->user_id) {
            return null;
        }
        $rules = ShiftCloseTime::all();
        $at = $rules->isEmpty() ? null : self::closeAt($log->started_at, $rules);
        $now ??= now();
        if (! $at || $now->lt($at->copy()->subMinutes(self::WARN_BEFORE_MINUTES))) {
            return null;
        }

        return ['at' => $at, 'deadline' => $at->copy()->addMinutes(self::GRACE_MINUTES), 'passed' => $now->gte($at)];
    }

    public static function enabled(): bool
    {
        $value = OperationalSetting::query()->value('shifts_auto_close');

        return $value === null || (bool) $value;
    }

    /** Cierra lo que ya venció. Devuelve cuántos turnos cerró. */
    public static function run(?Carbon $now = null): int
    {
        if (! self::enabled()) {
            return 0;
        }
        $rules = ShiftCloseTime::all();
        if ($rules->isEmpty()) {
            return 0;
        }

        $now ??= now();
        $closed = 0;
        foreach (StaffShiftLog::whereNull('ended_at')->get() as $log) {
            $at = self::closeAt($log->started_at, $rules);
            if (! $at) {
                continue;
            }
            // Recepción (turnos con usuario) tiene 30 min de margen para entregar y cuadrar; si
            // está en la pantalla de entrega no se le cierra (hasta el tope). Mucamas: a la hora.
            if ($log->user_id) {
                if ($now->lt($at->copy()->addMinutes(self::GRACE_MINUTES))) {
                    continue;
                }
                if (self::isDelivering($log) && $now->lt($at->copy()->addMinutes(self::MAX_EXTRA_MINUTES))) {
                    continue;
                }
            }
            if ($at->lessThanOrEqualTo($now)) {
                $log->update(['ended_at' => $at]);
                AuditLog::record(null, 'turno.cierre_automatico', 'StaffShiftLog', $log->id, null, ['staff_id' => $log->staff_id, 'user_id' => $log->user_id, 'ended_at' => $at->toIso8601String()]);
                $closed++;
            }
        }

        return $closed;
    }

    /** Primera hora de cierre posterior al inicio del turno (busca hasta 3 días adelante), o null. */
    public static function closeAt(Carbon $startedAt, Collection $rules): ?Carbon
    {
        $start = $startedAt->copy()->timezone(self::TZ);
        for ($offset = 0; $offset <= 3; $offset++) {
            $day = $start->copy()->startOfDay()->addDays($offset);
            $candidates = $rules->where('weekday', $day->isoWeekday())
                ->map(fn (ShiftCloseTime $r) => Carbon::parse($day->toDateString().' '.$r->close_time, self::TZ))
                ->filter(fn (Carbon $at) => $at->greaterThan($start))
                ->sort();
            if ($candidates->isNotEmpty()) {
                return $candidates->first();
            }
        }

        return null;
    }
}
