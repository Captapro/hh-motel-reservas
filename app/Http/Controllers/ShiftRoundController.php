<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\Booking\RoomBoardService;
use Illuminate\View\View;

/**
 * "Ronda de turno" -- protocolo del motel: al tomar el turno, el anfitrión
 * recorre todas las Playrooms que tiene a disposición (activas y libres en
 * este momento -- una ocupada no se puede inspeccionar) y llena la pauta de
 * inspección (rooms.inspections, ya existente) en cada una. Esta pantalla es
 * solo la lista/checklist de la ronda; el formulario en sí se reutiliza tal
 * cual -- ver RoomInspectionController.
 */
class ShiftRoundController extends Controller
{
    public function index(RoomBoardService $board, \App\Services\Shifts\ShiftRoundService $round): View
    {
        // El anfitrión cuenta su ronda desde que empezó SU turno (cada turno la hace de nuevo).
        $user = auth()->user();
        $today = \App\Services\Shifts\ShiftRoundService::since($user);
        $perShift = (bool) rescue(fn () => $user?->isRecepcion() && $user->openShiftLog(), false, false);

        // Solo las libres y listas admiten levantamiento: las demás se muestran
        // aparte, sin acción, para saber en qué está cada Playroom.
        $groups = $board->byCondition();
        $rooms = $groups['free']->map(fn (array $e) => $e['room'])->values();

        $reviewed = fn (Room $r) => $r->latestInspection && $r->latestInspection->created_at->gte($today);
        $byArrival = fn (array $e) => $e['status']['next_booking']?->starts_at?->timestamp ?? PHP_INT_MAX;

        // Lo que llega primero va arriba: las próximas salen de Pendientes para no repetirse.
        $upcoming = $groups['free']->filter(fn (array $e) => $e['status']['next_booking'])->sortBy($byArrival)->values();
        $upcomingIds = $upcoming->map(fn (array $e) => $e['room']->id);

        // En el sistema (no en el modo celular) se ve además el registro y recorrido de las rondas.
        $desk = ! session(\App\Http\Middleware\RestrictRondaSession::SESSION_KEY) && ! request()->boolean('ronda');

        return view('rooms.shift-round', [
            'desk' => $desk,
            'rounds' => $desk ? rescue(fn () => $round->recentRounds(), collect(), false) : collect(),
            'upcoming' => $upcoming,
            'pending' => $rooms->reject($reviewed)->whereNotIn('id', $upcomingIds)->values(),
            'pendingTotal' => $rooms->reject($reviewed)->count(),
            'done' => $rooms->filter($reviewed)->each->loadMissing('furniture')->values(),
            'total' => $rooms->count(),
            'aseo' => $groups['aseo']->sortBy($byArrival)->values(),
            'occupied' => $groups['occupied'],
            'out' => $groups['out'],
            'perShift' => $perShift,
            'previous' => rescue(fn () => $round->previousShift($user), null, false),
            'openNotes' => rescue(fn () => $round->openNotes(), collect(), false),
            'heatersOn' => (bool) (\App\Models\OperationalSetting::query()->value('inspect_heaters') ?? false),
        ]);
    }

    /** Estufas en la pauta: solo en invierno (lo cambia administración). */
    public function heaters(\Illuminate\Http\Request $request): \Illuminate\Http\RedirectResponse
    {
        $on = $request->boolean('on');
        \App\Models\OperationalSetting::current()->update(['inspect_heaters' => $on]);
        \App\Models\AuditLog::record($request->user()->id, 'ronda.estufas', 'OperationalSetting', 1, null, ['inspect_heaters' => $on]);

        return back()->with('status', $on ? 'La pauta vuelve a pedir revisar la estufa.' : 'La estufa ya no se pide en la pauta (fuera de temporada).');
    }

    /**
     * Cámara para escanear el QR de la puerta -- decodifica en el navegador
     * (jsQR) y navega directo a esa habitación; no pasa por el servidor
     * hasta que ya se sabe qué habitación es.
     */
    public function scan(): View
    {
        return view('rooms.qr-scan');
    }
}
