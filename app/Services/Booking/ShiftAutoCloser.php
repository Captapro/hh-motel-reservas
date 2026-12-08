<?php

namespace App\Services\Booking;

use App\Models\AuditLog;
use App\Models\OperationalSetting;
use App\Models\ShiftCloseTime;
use App\Models\StaffShiftLog;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Cierra solo los turnos abiertos cuando llega la hora de cierre del panel
 * «Cierre de turnos»: cada turno se cierra en la primera hora de cierre que
 * viene después de que empezó, y queda registrado con esa hora exacta (no con
 * la hora en que corrió el barrido). Sin horas cargadas no hace nada.
 */
class ShiftAutoCloser
{
    private const TZ = 'America/Santiago';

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
            if ($at && $at->lessThanOrEqualTo($now)) {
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
