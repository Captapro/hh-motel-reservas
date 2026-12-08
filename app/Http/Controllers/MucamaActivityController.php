<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\RoomCleaning;
use App\Models\Staff;
use App\Models\StaffShiftLog;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * "Dónde anda cada mucama ahora" para recepción -- distinto del panel de
 * mucamas (rooms.qr.mucama_panel), que es la vista operativa DE ELLAS. Esto
 * es la vista de seguimiento PARA recepción: a qué habitación fue cada una
 * la última vez y cuándo, con el estado actual de esa pieza como contexto,
 * la ruta de habitaciones que recorrió hoy, y el registro real de entrada/
 * salida de turno (StaffShiftLog).
 */
class MucamaActivityController extends Controller
{
    /** Un aseo abierto por más minutos que esto se marca como demorado en la tarjeta. */
    public const SLOW_CLEANING_MINUTES = 45;

    public function index(): View
    {
        // orderByDesc a secas ordena distinto según el motor: en Postgres los
        // NULL quedan PRIMERO en DESC (al revés que en MySQL/SQLite), así que
        // una mucama que nunca escaneó aparecería arriba de una que sí lo
        // hizo hace un rato -- se fuerza el orden explícito para que sea el
        // mismo sin importar el motor.
        StaffShiftLog::closeStale();

        // Solo las que están en turno real: el turno empieza cuando entran
        // al panel con su PIN y termina cuando salen.
        $mucamas = Staff::activeMucamas()
            ->whereHas('shiftLogs', fn ($q) => $q->whereNull('ended_at'))
            ->with(['lastQrRoom.category', 'shiftLogs' => fn ($q) => $q->whereNull('ended_at')])
            ->orderByRaw('last_qr_seen_at IS NULL')
            ->orderByDesc('last_qr_seen_at')
            ->get();

        $today = now('America/Santiago')->startOfDay();
        // Además de "empezó hoy", incluye cualquier turno que siga abierto
        // aunque haya empezado ayer -- si no, una mucama que entró antes de
        // medianoche y sigue trabajando desaparece de esta tabla mientras
        // el turno no se cierre.
        $todayLogs = StaffShiftLog::with(['staff', 'user'])
            ->where(fn ($q) => $q->where('started_at', '>=', $today)->orWhereNull('ended_at'))
            ->orderByDesc('started_at')
            ->get();

        $routesByStaff = $this->todaysRoutes($today);

        $open = RoomCleaning::with('room')->whereIn('staff_id', $mucamas->pluck('id'))->whereNull('finished_at')->get()->keyBy('staff_id');

        return view('mucamas.activity', [
            'mucamas' => $mucamas, 'todayLogs' => $todayLogs, 'routesByStaff' => $routesByStaff,
            'cleanings' => $this->todaysCleanings($today), 'openCleanings' => $open, 'slowMinutes' => self::SLOW_CLEANING_MINUTES,
        ]);
    }

    /**
     * Borra el registro de un aseo (prueba o error de la mucama). Solo toca
     * ese registro: ni la habitación ni su estado ni ninguna reserva. Si estaba
     * abierto, la mucama queda libre para empezar otro.
     */
    public function destroyCleaning(RoomCleaning $cleaning): RedirectResponse
    {
        $cleaning->loadMissing(['room', 'staff']);
        AuditLog::record(auth()->id(), 'aseo.registro_eliminado', 'RoomCleaning', $cleaning->id, [
            'room_id' => $cleaning->room_id, 'staff_id' => $cleaning->staff_id,
            'started_at' => $cleaning->started_at?->toIso8601String(), 'finished_at' => $cleaning->finished_at?->toIso8601String(),
        ], null);
        $label = $cleaning->staff->name.' · '.$cleaning->room->name;
        $cleaning->delete();

        return redirect()->route('mucamas.activity')->with('status', 'Registro de aseo eliminado ('.$label.').');
    }

    /** Aseos del día con su duración y el tiempo que pasó desde el aseo anterior de la misma mucama. */
    private function todaysCleanings(Carbon $today): Collection
    {
        return RoomCleaning::with(['room', 'staff'])->where('started_at', '>=', $today)->orderBy('started_at')->get()
            ->groupBy('staff_id')
            ->flatMap(function (Collection $rows) {
                $previous = null;

                return $rows->map(function (RoomCleaning $cleaning) use (&$previous) {
                    $gap = $previous?->finished_at ? (int) $previous->finished_at->diffInMinutes($cleaning->started_at) : null;
                    $previous = $cleaning;

                    return ['cleaning' => $cleaning, 'gap' => $gap];
                });
            })
            ->sortByDesc(fn (array $row) => $row['cleaning']->started_at->timestamp)->values();
    }

    /**
     * Resumen liviano para el polling del navegador (ver el <script> de la
     * vista) -- así recepción se entera de un cambio sin esperar el
     * refresco completo de la página cada 30s.
     */
    public function status(): JsonResponse
    {
        StaffShiftLog::closeStale();
        $mucamas = Staff::activeMucamas()->whereHas('shiftLogs', fn ($q) => $q->whereNull('ended_at'))->get(['id', 'name', 'last_qr_room_id', 'last_qr_seen_at']);
        $roomNames = Room::whereIn('id', $mucamas->pluck('last_qr_room_id')->filter())->pluck('name', 'id');
        $today = now('America/Santiago')->startOfDay();
        $open = RoomCleaning::with('room')->whereIn('staff_id', $mucamas->pluck('id'))->whereNull('finished_at')->get()->keyBy('staff_id');
        $done = RoomCleaning::whereIn('staff_id', $mucamas->pluck('id'))->where('started_at', '>=', $today)->whereNotNull('finished_at')
            ->selectRaw('staff_id, count(*) as n')->groupBy('staff_id')->pluck('n', 'staff_id');

        return response()->json($mucamas->map(fn (Staff $m) => [
            'id' => $m->id,
            'name' => $m->name,
            'room' => $m->last_qr_room_id ? ($roomNames[$m->last_qr_room_id] ?? null) : null,
            'seen_at' => $m->last_qr_seen_at?->toIso8601String(),
            // Cambia al empezar o terminar un aseo: así el aviso en vivo también los detecta.
            'cleaning' => $open->has($m->id) ? $open[$m->id]->room->name : null,
            'cleaning_key' => ($open[$m->id]->id ?? 0).'-'.($done[$m->id] ?? 0),
        ])->values());
    }

    /**
     * Historial de hoy por mucama: no solo POR DÓNDE pasó (qr_visita,
     * "entrada"), sino también qué DEJÓ ENTREGADO ahí -- aseo_reportado
     * (limpieza lista) y revision_previa (habitación confirmada para una
     * próxima reserva). Los tres eventos comparten room_id/staff_id en
     * new_value, así que se mezclan en una sola línea de tiempo por orden
     * de hora real, cada uno con su propia etiqueta.
     *
     * @return Collection<int, Collection>
     */
    private function todaysRoutes(Carbon $today): Collection
    {
        $labels = [
            'habitacion.qr_visita' => ['icon' => '🚪', 'text' => 'entrada'],
            'habitacion.aseo_reportado' => ['icon' => '✓', 'text' => 'aseo entregado'],
            'habitacion.revision_previa' => ['icon' => '✓', 'text' => 'revisión confirmada'],
        ];

        $logs = AuditLog::whereIn('action', array_keys($labels))
            ->where('created_at', '>=', $today)
            ->orderBy('created_at')
            ->get();

        $roomIds = $logs->map(fn (AuditLog $log) => (int) $log->entity_id)->unique();
        $roomNames = Room::whereIn('id', $roomIds)->pluck('name', 'id');

        return $logs->groupBy(fn (AuditLog $log) => $log->new_value['staff_id'] ?? 0)
            ->map(fn ($group) => $group->map(fn (AuditLog $log) => [
                'room' => $roomNames[(int) $log->entity_id] ?? '?',
                'at' => $log->created_at->timezone('America/Santiago')->format('H:i'),
                'icon' => $labels[$log->action]['icon'],
                'label' => $labels[$log->action]['text'],
            ]));
    }
}
