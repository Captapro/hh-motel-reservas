<?php

namespace App\Http\Controllers;

use App\Models\RoomCleaning;
use App\Models\StaffShiftLog;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Rendimiento del aseo: cuántas habitaciones se limpiaron y cuánto tardaron,
 * por categoría, por mucama y por día. Sale de los aseos que las mucamas
 * empiezan y terminan en su panel (RoomCleaning).
 */
class AseoPerformanceController extends Controller
{
    public function index(Request $request): View
    {
        $tz = 'America/Santiago';
        $today = now($tz)->startOfDay();
        $period = in_array($request->query('periodo'), ['hoy', 'semana', 'mes', 'todo'], true) ? $request->query('periodo') : 'semana';

        $from = match ($period) {
            'hoy' => $today->copy(),
            'semana' => $today->copy()->startOfWeek(),
            'mes' => $today->copy()->startOfMonth(),
            default => Carbon::create(2020, 1, 1, 0, 0, 0, $tz),
        };
        $to = now($tz)->endOfDay();

        $all = RoomCleaning::with(['room.category', 'staff'])
            ->where('started_at', '>=', $from)->where('started_at', '<=', $to)
            ->get();

        $done = $all->filter(fn (RoomCleaning $c) => $c->finished_at)->values();
        $mins = fn (Collection $rows) => $rows->map(fn (RoomCleaning $c) => $c->minutes())->filter(fn ($m) => $m !== null);
        $avg = fn (Collection $m) => $m->isEmpty() ? null : (int) round($m->avg());

        $summarize = function (Collection $rows) use ($mins, $avg) {
            $m = $mins($rows);

            return ['count' => $rows->count(), 'avg' => $avg($m), 'min' => $m->min(), 'max' => $m->max(), 'total' => (int) $m->sum()];
        };

        $byCategory = $done->groupBy(fn (RoomCleaning $c) => $c->room?->category?->name ?? 'Sin categoría')
            ->map($summarize)->sortKeys();
        $byStaff = $done->groupBy(fn (RoomCleaning $c) => $c->staff?->name ?? 'Sin mucama')
            ->map($summarize)->sortByDesc('count');
        $byDay = $done->groupBy(fn (RoomCleaning $c) => $c->started_at->timezone($tz)->format('Y-m-d'))
            ->map($summarize)->sortKeysDesc();
        $byHour = $done->groupBy(fn (RoomCleaning $c) => (int) $c->started_at->timezone($tz)->format('G'))
            ->map(fn (Collection $rows) => $rows->count())->sortKeys();
        $slowest = $done->sortByDesc(fn (RoomCleaning $c) => $c->minutes())->take(8)->values();

        [$team, $matrix, $matrixStaff] = $this->teamAnalytics($done, $from, $to);

        return view('aseo.performance', [
            'team' => $team,
            'matrix' => $matrix,
            'matrixStaff' => $matrixStaff,
            'longMinutes' => self::MAX_VALID_MINUTES,
            'period' => $period,
            'from' => $from,
            'total' => $summarize($done),
            'open' => $all->count() - $done->count(),
            'byCategory' => $byCategory,
            'byStaff' => $byStaff,
            'byDay' => $byDay->take(31),
            'byHour' => $byHour,
            'slowest' => $slowest,
        ]);
    }

    /** Un aseo de más de esto se da por olvidado (no lo terminaron a tiempo) y no entra en los promedios del equipo. */
    public const MAX_VALID_MINUTES = 180;

    /** Con menos aseos que esto no se calcula la eficiencia: sería ruido. */
    public const MIN_FOR_EFFICIENCY = 3;

    /**
     * Analítica por integrante: aseos, promedio propio, eficiencia contra el
     * equipo (mismo tipo de Playroom, para que limpiar piezas grandes no
     * castigue a nadie), aseos por hora de turno y % del turno limpiando; y
     * la tabla Playroom × mucama con el promedio de cada una.
     *
     * @return array{0: Collection, 1: Collection, 2: Collection}
     */
    private function teamAnalytics(Collection $done, Carbon $from, Carbon $to): array
    {
        $valid = $done->filter(fn (RoomCleaning $c) => $c->staff_id && $c->minutes() !== null && $c->minutes() <= self::MAX_VALID_MINUTES)->values();

        // Promedio del equipo por categoría = la vara contra la que se mide a cada una.
        $teamAvgByCategory = $valid->groupBy(fn (RoomCleaning $c) => $c->room?->category_id ?? 0)
            ->map(fn (Collection $rows) => $rows->avg(fn (RoomCleaning $c) => $c->minutes()));

        $shiftMinutes = StaffShiftLog::whereNotNull('staff_id')->where('started_at', '>=', $from)->where('started_at', '<=', $to)->get()
            ->groupBy('staff_id')->map(fn (Collection $logs) => $logs->sum(fn (StaffShiftLog $l) => $l->durationMinutes()));

        $team = $valid->groupBy('staff_id')->map(function (Collection $rows) use ($teamAvgByCategory, $shiftMinutes) {
            $actual = $rows->sum(fn (RoomCleaning $c) => $c->minutes());
            $expected = $rows->sum(fn (RoomCleaning $c) => $teamAvgByCategory[$c->room?->category_id ?? 0] ?? $c->minutes());
            $shift = (int) ($shiftMinutes[$rows->first()->staff_id] ?? 0);

            return [
                'name' => $rows->first()->staff?->name ?? 'Sin mucama',
                'count' => $rows->count(),
                'rooms' => $rows->pluck('room_id')->unique()->count(),
                'avg' => (int) round($rows->avg(fn (RoomCleaning $c) => $c->minutes())),
                'efficiency' => $rows->count() >= self::MIN_FOR_EFFICIENCY && $actual > 0 ? (int) round($expected / $actual * 100) : null,
                'per_hour' => $shift > 0 ? round($rows->count() / ($shift / 60), 2) : null,
                'busy_pct' => $shift > 0 ? min(100, (int) round($actual / $shift * 100)) : null,
                'shift_minutes' => $shift,
            ];
        })->sortByDesc(fn (array $r) => $r['efficiency'] ?? -1)->values();

        $matrixStaff = $valid->pluck('staff')->filter()->unique('id')->sortBy('name')->values();
        $matrix = $valid->groupBy(fn (RoomCleaning $c) => $c->room_id)->map(function (Collection $rows) use ($matrixStaff) {
            $first = $rows->first();

            return [
                'room' => $first->room?->name ?? '?',
                'category' => $first->room?->category?->name ?? '',
                'team_avg' => (int) round($rows->avg(fn (RoomCleaning $c) => $c->minutes())),
                'team_count' => $rows->count(),
                'cells' => $matrixStaff->mapWithKeys(function ($staff) use ($rows) {
                    $mine = $rows->where('staff_id', $staff->id);

                    return [$staff->id => $mine->isEmpty() ? null : ['avg' => (int) round($mine->avg(fn (RoomCleaning $c) => $c->minutes())), 'count' => $mine->count()]];
                })->all(),
            ];
        })->sortBy('room')->values();

        return [$team, $matrix, $matrixStaff];
    }
}
