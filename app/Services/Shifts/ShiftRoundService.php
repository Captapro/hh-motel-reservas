<?php

namespace App\Services\Shifts;

use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\ShiftHandover;
use App\Models\ShiftNote;
use App\Models\StaffShiftLog;
use App\Models\User;
use App\Services\Booking\RoomBoardService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * La ronda del anfitrión al tomar el turno: en qué estado recibe los Playrooms
 * (ocupadas, en aseo, listas, con falla, fuera de servicio), qué revisó y qué
 * dejó anotado el turno anterior, qué novedades del cuaderno siguen abiertas,
 * y cuánto de su ronda lleva (cuenta desde que empezó SU turno, no desde las 00:00).
 */
class ShiftRoundService
{
    public function __construct(private RoomBoardService $board) {}

    /** Desde cuándo cuenta la ronda: el inicio del turno del anfitrión; para los demás, el día. */
    public static function since(?User $user): Carbon
    {
        $log = $user?->isRecepcion() ? rescue(fn () => $user->openShiftLog(), null, false) : null;

        return $log?->started_at?->copy() ?? now('America/Santiago')->startOfDay();
    }

    /**
     * Estado de los Playrooms ahora, para confirmar al recibir el turno.
     *
     * @return array<string, Collection<int, Room>>
     */
    public function roomStates(): array
    {
        $groups = $this->board->byCondition();
        $rooms = fn (string $key) => $groups[$key]->map(fn (array $e) => $e['room'])->values();
        $free = $rooms('free');

        return [
            'occupied' => $rooms('occupied'),
            'aseo' => $rooms('aseo'),
            'ready' => $free->reject(fn (Room $r) => $r->latestInspection?->hasPendingFailure())->values(),
            'failure' => $free->filter(fn (Room $r) => $r->latestInspection?->hasPendingFailure())->values(),
            'out' => $rooms('out'),
        ];
    }

    /**
     * Cuánto de la ronda lleva este turno: Playrooms listas revisadas desde que empezó.
     * Se guarda 1 minuto para no recalcular el tablero en cada clic.
     *
     * @return array{done: int, total: int}|null
     */
    public function progress(StaffShiftLog $log): ?array
    {
        return Cache::remember('shift.round.'.$log->id, 60, function () use ($log) {
            $free = $this->board->byCondition()['free']->map(fn (array $e) => $e['room']);
            if ($free->isEmpty()) {
                return ['done' => 0, 'total' => 0];
            }
            $done = RoomInspection::whereIn('room_id', $free->pluck('id'))->where('created_at', '>=', $log->started_at)
                ->distinct()->count('room_id');

            return ['done' => (int) $done, 'total' => $free->count()];
        });
    }

    /**
     * El turno de recepción anterior al que empieza ahora: quién era, qué revisó en su
     * ronda (con fallas y observaciones), qué anotó al entregar y qué dejó en el cuaderno.
     *
     * @return array{name: string, from: Carbon, to: Carbon, delivered: bool, handover_notes: ?string, inspections: Collection, notes: Collection}|null
     */
    public function previousShift(?User $current): ?array
    {
        // El último turno de recepción ya cerrado (puede haberse entregado un rato después
        // de que este empezó, si se superponen).
        $log = StaffShiftLog::with('user')->whereNotNull('user_id')->whereNotNull('ended_at')
            ->where('ended_at', '<=', now())->latest('ended_at')->first();
        if (! $log) {
            return null;
        }
        $handover = ShiftHandover::where('staff_shift_log_id', $log->id)->where('kind', 'entregar')->latest('id')->first();
        $name = $log->user?->name ?? 'Anfitrión';

        return [
            'name' => $name,
            'from' => $log->started_at,
            'to' => $log->ended_at,
            'delivered' => (bool) $handover,
            'handover_notes' => $handover?->notes,
            'inspections' => RoomInspection::with('room.furniture')->whereBetween('created_at', [$log->started_at, $log->ended_at])
                ->latest()->get(),
            'notes' => ShiftNote::with('room')->where('user_id', $log->user_id)->whereBetween('created_at', [$log->started_at, $log->ended_at])
                ->latest()->get(),
        ];
    }

    /**
     * Las últimas rondas hechas, la más nueva primero: una ronda es la seguidilla de
     * levantamientos de una misma persona. Se arma con los levantamientos y no con los
     * turnos, porque la ronda con PIN desde el celular no abre turno.
     *
     * @return Collection<int, array{name: string, from: Carbon, to: Carbon, rooms: int, failures: int, steps: Collection}>
     */
    public function recentRounds(int $days = 7, int $limit = 10): Collection
    {
        $rounds = [];
        $open = [];
        RoomInspection::with('room.furniture')->where('created_at', '>=', now()->subDays($days))
            ->orderBy('created_at')->orderBy('id')->get()
            ->each(function (RoomInspection $insp) use (&$rounds, &$open) {
                $who = $insp->inspected_by;
                $i = $open[$who] ?? null;
                // Más de 2 horas sin revisar nada: es otra ronda.
                if ($i === null || $rounds[$i]->last()->created_at->diffInMinutes($insp->created_at) > 120) {
                    $rounds[] = collect();
                    $i = $open[$who] = array_key_last($rounds);
                }
                $rounds[$i]->push($insp);
            });

        return collect($rounds)->map(fn (Collection $steps) => [
            'name' => $steps->first()->inspected_by,
            'from' => $steps->first()->created_at,
            'to' => $steps->last()->created_at,
            'rooms' => $steps->unique('room_id')->count(),
            'failures' => $steps->where('needs_maintenance', true)->count(),
            'steps' => $steps,
        ])->sortByDesc(fn (array $r) => $r['to']->timestamp)->take($limit)->values();
    }

    /** Novedades del cuaderno que quedaron pendientes y nadie resolvió todavía. */
    public function openNotes(): Collection
    {
        return ShiftNote::with(['user', 'staff', 'room'])->where('pending', true)->whereNull('resolved_at')
            ->latest()->limit(30)->get();
    }
}
