<?php

namespace App\Support;

use App\Models\StaffShiftLog;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quién está en recepción ahora: anfitriones con turno abierto o con la sesión usada hace
 * poco. Lo ve administración/soporte en la barra superior, para saber qué sesión está abierta.
 */
class ReceptionPresence
{
    /** Sesión usada en estos minutos = conectado. */
    public const ACTIVE_MINUTES = 10;

    /** Hasta cuánto atrás se muestra una sesión sin turno abierto. */
    public const RECENT_MINUTES = 60;

    /**
     * @return Collection<int, array{name: string, shift_since: ?Carbon, last_seen: ?Carbon, active: bool, device: ?string}>
     */
    public static function current(): Collection
    {
        // Va en la barra de todas las pantallas: si algo falla aquí, no debe botar la página.
        try {
            return self::compute();
        } catch (\Illuminate\Database\QueryException) {
            return collect();
        }
    }

    private static function compute(): Collection
    {
        $hosts = User::where('role', 'recepcion')->where('is_active', true)->get(['id', 'name']);
        if ($hosts->isEmpty()) {
            return collect();
        }
        $ids = $hosts->pluck('id');

        $shifts = StaffShiftLog::whereIn('user_id', $ids)->whereNull('ended_at')
            ->where('started_at', '>=', now()->subHours(StaffShiftLog::MAX_SHIFT_HOURS))
            ->orderBy('started_at')->get()->keyBy('user_id');

        $sessions = collect();
        if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
            $sessions = DB::table(config('session.table', 'sessions'))->whereIn('user_id', $ids)
                ->where('last_activity', '>=', now()->subMinutes(self::RECENT_MINUTES)->timestamp)
                ->orderByDesc('last_activity')->get(['user_id', 'last_activity', 'user_agent'])
                ->unique('user_id')->keyBy('user_id');
        }

        return $hosts->map(function (User $host) use ($shifts, $sessions) {
            $shift = $shifts->get($host->id);
            $session = $sessions->get($host->id);
            if (! $shift && ! $session) {
                return null;
            }
            $lastSeen = $session ? Carbon::createFromTimestamp($session->last_activity) : null;

            return [
                'name' => $host->name,
                'shift_since' => $shift?->started_at,
                'last_seen' => $lastSeen,
                'active' => $lastSeen !== null && $lastSeen->gte(now()->subMinutes(self::ACTIVE_MINUTES)),
                'device' => $session ? self::device((string) $session->user_agent) : null,
            ];
        })->filter()->sortByDesc(fn (array $p) => [$p['active'], $p['shift_since'] !== null, $p['last_seen']?->timestamp ?? 0])->values();
    }

    private static function device(string $agent): ?string
    {
        return match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Macintosh') => 'Mac',
            str_contains($agent, 'Windows') => 'Windows',
            default => null,
        };
    }
}
