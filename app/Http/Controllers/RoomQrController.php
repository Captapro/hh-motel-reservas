<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\RoomCleaning;
use App\Models\ShiftNote;
use App\Models\Staff;
use App\Services\Booking\RoomBoardService;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Páginas detrás del QR pegado en la puerta de cada Playroom y del QR
 * general de mucamas. show()/image() son públicas (solo muestran estado, no
 * hay nada sensible ni que romper); reportAseo() y mucamaPanel() exigen
 * sesión de mucama (middleware 'mucama', ver EnsureMucamaSession) -- antes
 * cualquiera con el link podía reportar "a nombre de" cualquier mucama
 * eligiéndola de una lista, ahora reporta la que efectivamente inició sesión.
 */
class RoomQrController extends Controller
{
    public function show(Request $request, Room $room, RoomBoardService $board): View
    {
        $mucamaId = $request->session()->get('mucama_staff_id');
        $mucama = $mucamaId ? Staff::activeMucamas()->find($mucamaId) : null;

        // "Dónde anda cada mucama ahora" para recepción -- se actualiza con
        // cada visita a un QR de Playroom, no solo al reportar aseo listo,
        // así se ve también cuando recién llegó a mirar una pieza. La ruta
        // del día (AuditLog) solo agrega una entrada cuando CAMBIA de
        // Playroom -- si refresca la misma página varias veces no infla
        // la ruta con la misma parada repetida.
        if ($mucama) {
            if ($mucama->last_qr_room_id !== $room->id) {
                AuditLog::record(null, 'habitacion.qr_visita', 'Room', $room->id, null, ['staff_id' => $mucama->id, 'staff_name' => $mucama->name]);
            }
            $mucama->update(['last_qr_room_id' => $room->id, 'last_qr_seen_at' => now()]);
            // Abrir el QR de la puerta con la cámara del teléfono también vale como escaneo para empezar/terminar el aseo.
            $request->session()->put('mucama_qr_at.'.$room->id, now()->timestamp);
        }

        $status = $board->statusFor($room);
        $scannedAt = $request->session()->get('qr_scanned_at.'.$room->id);
        $hasValidScan = $scannedAt && (now()->timestamp - $scannedAt) <= RoomInspectionController::SCAN_VALID_SECONDS;

        return view('rooms.qr-show', [
            'room' => $room,
            'mucama' => $mucama,
            'nextBooking' => $status['next_booking'],
            'occupancy' => $status['occupancy'],
            'hasValidScan' => $hasValidScan,
            'mucamaOpenHere' => $mucama ? RoomCleaning::where('room_id', $room->id)->where('staff_id', $mucama->id)->whereNull('finished_at')->exists() : true,
        ]);
    }

    /**
     * Cuando el anfitrión llega a un Playroom de la ronda y lo encuentra
     * ocupada -- no se puede inspeccionar con el huésped adentro. Deja
     * registro de que se pasó a verla (quién y cuándo) sin crear una
     * inspección real, y sigue la ronda -- la pieza queda pendiente para
     * cuando se desocupe, no se pierde de la lista.
     */
    public function acknowledgeOccupied(Request $request, Room $room): RedirectResponse
    {
        AuditLog::record(auth()->id(), 'habitacion.ronda_ocupada', 'Room', $room->id, null, ['room_name' => $room->name]);

        $statusMessage = $room->name.' está ocupada -- la salteamos, queda pendiente para cuando se desocupe.';

        if ($request->boolean('from_ronda')) {
            return redirect()->route('shift_round.index')->with('status', $statusMessage);
        }

        return redirect()->route('rooms.qr.show', $room)->with('status', $statusMessage);
    }

    /**
     * Llamado por JS desde la cámara de escaneo (rooms/qr-scan.blade.php)
     * justo antes de navegar al Playroom decodificado -- deja una marca
     * en la sesión de que ESTE dispositivo escaneó ESTA Playroom hace
     * poco. RoomInspectionController::create() la exige cuando llega con
     * ?qr=1, así "Hacer inspección completa" no se puede alcanzar solo
     * tipeando o guardando el link del Playroom -- hay que haber
     * pasado por la cámara de verdad.
     */
    public function confirmScan(Request $request, Room $room): JsonResponse
    {
        $request->session()->put('qr_scanned_at.'.$room->id, now()->timestamp);

        return response()->json(['ok' => true]);
    }

    /**
     * Confirma que el Playroom quedó revisado/en condiciones ANTES de que
     * llegue el próximo huésped -- distinto de "aseo listo" (que es sobre la
     * limpieza en sí): esto es un último vistazo justo antes de la llegada.
     */
    public function confirmRoomReady(Request $request, Room $room, RoomBoardService $board): RedirectResponse
    {
        if ($room->operational_status !== 'activa') {
            return back()->withErrors(['pin' => 'Este Playroom pasó a '.$room->operational_status.' -- no se puede confirmar como lista todavía.']);
        }

        $next = $board->statusFor($room)['next_booking'];

        if (! $next) {
            return back()->withErrors(['pin' => 'Este Playroom ya no tiene una próxima reserva para confirmar.']);
        }

        /** @var Staff $mucama */
        $mucama = $request->attributes->get('mucama');

        $next->update(['room_checked_at' => now(), 'room_checked_by' => $mucama->name]);
        AuditLog::record(null, 'habitacion.revision_previa', 'Room', $room->id, null, [
            ...$next->only(['room_checked_at', 'room_checked_by']),
            'staff_id' => $mucama->id,
        ]);

        return redirect()->route('rooms.qr.show', $room)->with('status', '¡Gracias, '.$mucama->name.'! Quedó confirmada para la próxima reserva.');
    }

    /**
     * PNG del QR para imprimir y pegar en la puerta -- codifica la misma
     * URL pública de show(), nada sensible, así que no hace falta login
     * para verla (igual que las fotos del catálogo).
     */
    public function image(Room $room): Response
    {
        return $this->qrPng(route('rooms.qr.show', $room), $room->name);
    }

    public function mucamaPanelImage(): Response
    {
        return $this->qrPng(route('rooms.qr.mucama_panel'), 'Panel de mucamas');
    }

    /**
     * QR para que el anfitrión de turno entre directo a "Ronda de turno"
     * (ShiftRoundController) -- apunta a una ruta auth, así que si nadie ha
     * iniciado sesión en ese dispositivo, Laravel lo manda al login y
     * después de entrar lo redirige solo de vuelta acá.
     */
    public function shiftRoundImage(): Response
    {
        return $this->qrPng(route('shift_round.index'), 'Ronda de turno');
    }

    private function qrPng(string $url, string $label): Response
    {
        $result = (new Builder(
            writer: new PngWriter,
            data: $url,
            size: 400,
            margin: 12,
            labelText: $label,
        ))->build();

        return response($result->getString(), 200, ['Content-Type' => $result->getMimeType()]);
    }

    public function reportAseo(Request $request, Room $room): RedirectResponse
    {
        if ($room->operational_status !== 'aseo') {
            return back()->withErrors(['pin' => 'Este Playroom ya no está esperando aseo -- puede que alguien ya lo haya confirmado.']);
        }
        if ($room->aseo_reported_at) {
            return back()->with('status', 'Ya estaba reportada -- recepción todavía tiene que confirmarla.');
        }
        if (! MucamaWorkController::hasScanned($request, $room)) {
            return back()->withErrors(['pin' => 'Escanea de nuevo el QR de la puerta de '.$room->name.' para reportar el aseo.']);
        }

        /** @var Staff $mucama */
        $mucama = $request->attributes->get('mucama');

        $old = $room->only(['aseo_reported_by', 'aseo_reported_at']);
        $room->update(['aseo_reported_by' => $mucama->name, 'aseo_reported_at' => now()]);
        // Si lo empezó desde su panel y terminó con el QR de la puerta, el aseo igual se cierra.
        RoomCleaning::where('room_id', $room->id)->where('staff_id', $mucama->id)->whereNull('finished_at')->update(['finished_at' => now()]);
        AuditLog::record(null, 'habitacion.aseo_reportado', 'Room', $room->id, $old, [
            ...$room->only(['aseo_reported_by', 'aseo_reported_at']),
            'staff_id' => $mucama->id,
        ]);

        $released = \App\Services\Booking\AseoAutoConfirm::releaseIfOff($room, $mucama->name, $mucama->id);

        return redirect()->route('rooms.qr.show', $room)->with('status', '¡Gracias, '.$mucama->name.'! '.($released ? 'El Playroom ya quedó disponible.' : 'Recepción ya puede confirmarlo.'));
    }

    /**
     * Panel general de mucamas -- QR único, no por Playroom. Solo lo
     * operativo del día: qué falta hacer y qué viene, nada de cliente ni
     * de dinero.
     */
    public function mucamaPanel(Request $request, RoomBoardService $board): View
    {
        $groups = $board->byCondition();

        // Prioridad: la que tiene una reserva agendada más próxima primero
        // (por más urgente que sea limpiarla), las que no tienen nada
        // encima todavía agendado van al final -- next_booking se calcula
        // igual aunque la pieza esté en 'aseo', no hace falta nada nuevo acá.
        $pendingAseo = $groups['aseo']->filter(fn (array $e) => ! $e['room']->aseo_reported_at)
            ->sortBy(fn (array $e) => $e['status']['next_booking']?->starts_at?->timestamp ?? PHP_INT_MAX)
            ->values();
        $reportedAseo = $groups['aseo']->filter(fn (array $e) => $e['room']->aseo_reported_at)->values();
        $upcoming = $groups['free']->filter(fn (array $e) => $e['status']['next_booking'])
            ->sortBy(fn (array $e) => $e['status']['next_booking']->starts_at)
            ->values();

        $mucama = $request->attributes->get('mucama');
        $open = RoomCleaning::with(['room', 'staff'])->whereNull('finished_at')->get();

        // Fijas y urgentes que todavía no confirma (o que editaron después): van arriba como aviso.
        $notes = ShiftNote::today();
        $reads = rescue(fn () => \Illuminate\Support\Facades\DB::table('shift_note_staff_reads')->where('staff_id', $mucama->id)->pluck('read_at', 'shift_note_id'), collect(), false);
        $alerts = $notes->filter(fn (ShiftNote $n) => ($n->pinned || $n->urgent) && $n->staff_id !== $mucama->id
            && (! isset($reads[$n->id]) || $n->updated_at->gt(\Carbon\Carbon::parse($reads[$n->id]))))->values();

        return view('rooms.qr-mucama-panel', [
            'shift' => $mucama->openShiftLog(),
            'current' => $open->firstWhere('staff_id', $mucama->id),
            'openByRoom' => $open->where('staff_id', '!=', $mucama->id)->keyBy('room_id'),
            'doneToday' => RoomCleaning::where('staff_id', $mucama->id)->whereNotNull('finished_at')
                ->where('started_at', '>=', now('America/Santiago')->startOfDay())->get(),
            'rooms' => Room::orderBy('name')->get(['id', 'name']),
            'todayNotes' => $notes->whereNotIn('id', $alerts->pluck('id'))->values(),
            'alerts' => $alerts,
            'pendingAseo' => $pendingAseo,
            'reportedAseo' => $reportedAseo,
            'occupied' => $groups['occupied'],
            'outOfService' => $groups['out'],
            'upcoming' => $upcoming,
            'mucama' => $mucama,
            'shortages' => rescue(fn () => \App\Models\SupplyShortage::pending()->get()->keyBy('room_inspection_id'), collect(), false),
            'maintenance' => Room::with(['latestInspection', 'furniture'])->orderBy('name')->get()
                ->filter(fn (Room $r) => $r->latestInspection?->hasPendingFailure())->values(),
        ]);
    }
}
