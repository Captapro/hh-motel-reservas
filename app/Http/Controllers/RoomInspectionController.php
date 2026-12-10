<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InspectionPhoto;
use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\StaffNotice;
use App\Services\Booking\RoomInspectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class RoomInspectionController extends Controller
{
    /**
     * Cuánto dura válida la marca de "escaneó este Playroom" (ver
     * RoomQrController::confirmScan) -- suficiente para completar el
     * formulario sin apuro, corto para que no sirva de shortcut permanente
     * guardando el link.
     */
    public const SCAN_VALID_SECONDS = 600;

    public function create(Request $request, Room $room): View|RedirectResponse
    {
        // Si vino marcado como "desde el QR" (Ronda de turno), exige haber
        // pasado de verdad por la cámara de escaneo -- si no, no se puede
        // llegar acá solo con el link guardado o tipeando la URL.
        if ($request->boolean('qr')) {
            if ($room->operational_status !== 'activa') {
                return redirect()->route('rooms.qr.show', $room)
                    ->withErrors(['pin' => 'Este Playroom no está en condiciones de levantamiento hasta que quede lista.']);
            }

            $scannedAt = $request->session()->get('qr_scanned_at.'.$room->id);
            if (! $scannedAt || (now()->timestamp - $scannedAt) > self::SCAN_VALID_SECONDS) {
                return redirect()->route('rooms.qr.show', $room)
                    ->withErrors(['pin' => 'Tenés que escanear el QR de este Playroom con la cámara antes de inspeccionarlo.']);
            }
        }

        $room->load(['category', 'furniture.category']);
        $lastInspection = $room->inspections()->latest()->first();

        return view('rooms.inspection', ['room' => $room, 'lastInspection' => $lastInspection]);
    }

    public function store(Request $request, Room $room, RoomInspectionService $service): RedirectResponse
    {
        $validated = $request->validate([
            'inspected_by' => ['required', 'string', 'max:100'],
            'shift' => ['required', 'in:Mañana,Tarde,Noche,Madrugada'],
            ...$service->validationRules(),
            'from_ronda' => ['nullable', 'boolean'],
            'from_qr' => ['nullable', 'boolean'],
        ]);

        // Una falla sin explicación no sirve a mantención (ni a quien recibe el aviso): se pide el detalle.
        if ($service->hasFailure($validated) && blank($validated['notes'] ?? null) && blank($validated['defects'] ?? null)) {
            return back()->withInput()->withErrors(['defects' => 'Marcaste una falla: describe qué falla en «Desperfectos encontrados» u «Observaciones», o vuelve a marcar OK.']);
        }

        $inspection = $service->submit($request, $room, $validated, $validated['inspected_by']);

        AuditLog::record(auth()->id(), 'habitacion.inspeccionar', 'Room', $room->id, null, $inspection->toArray());

        if ($inspection->needs_maintenance) {
            StaffNotice::alertAdmins(auth()->id(), $room->name.' necesita mantención', 'Inspección de '.$inspection->inspected_by.($inspection->notes ? ': '.Str::limit($inspection->notes, 160) : ''));
        }

        $statusMessage = $inspection->needs_maintenance
            ? 'Inspección guardada — '.$room->name.' necesita mantención.'
            : 'Inspección guardada — '.$room->name.' está en buen estado.';

        if ($request->boolean('from_ronda')) {
            return redirect()->route('shift_round.index')->with('status', $statusMessage);
        }

        // Si vino del QR de la puerta (anfitrión escaneando ese Playroom en
        // particular, no navegando desde el tablero), vuelve ahí mismo en vez
        // de mandarlo al tablero -- sigue en el mismo lugar físico.
        if ($request->boolean('from_qr')) {
            return redirect()->route('rooms.qr.show', $room)->with('status', $statusMessage);
        }

        return redirect()->route('rooms.board')->with('status', $statusMessage);
    }

    /**
     * Panel de mantención: última inspección de cada Playroom, para ver de
     * un vistazo cuáles necesitan revisión y cuáles nunca se inspeccionaron.
     */
    public function panel(): View
    {
        $rooms = Room::with(['category', 'latestInspection', 'furniture'])
            ->get()
            ->sortBy(fn (Room $room) => sprintf('%03d-%s', $room->category->display_order, $room->name))
            ->values();

        $entries = $rooms->map(fn (Room $room) => [
            'room' => $room,
            'inspection' => $room->latestInspection,
        ]);

        return view('rooms.inspection-panel', [
            'needsMaintenance' => $entries->filter(fn (array $e) => $e['inspection']?->hasPendingFailure())->values(),
            'recentlyResolved' => RoomInspection::with('room')->whereNotNull('resolved_at')->where('resolved_at', '>=', now()->subDays(7))
                ->latest('resolved_at')->take(20)->get(),
        ]);
    }

    /** Recepción o administración da por corregida la falla de la última inspección de un Playroom. */
    public function resolve(Request $request, RoomInspection $inspection): RedirectResponse
    {
        $data = $request->validate(['resolved_note' => ['nullable', 'string', 'max:500']]);
        $name = $inspection->room->name;
        if (! $inspection->resolve($request->user()->name, $data['resolved_note'] ?? null, $request->user()->id)) {
            return back()->withErrors(['resolved_note' => 'Esa falla ya estaba corregida o hay una inspección más nueva de '.$name.'.']);
        }

        return back()->with('status', $name.': falla marcada como corregida.');
    }

    /**
     * Soporte: quita de Mantención los Playrooms cuya última inspección marcó falla pero no dejó
     * ningún detalle (ni nota, ni desperfectos, ni fotos) -- el caso de una ronda mal llenada.
     * Solo cambia esa marca; el resto de la inspección queda como estaba. También borra los
     * avisos «necesita mantención» de esos Playrooms.
     */
    public function dismissEmpty(): RedirectResponse
    {
        $dismissed = [];
        foreach (Room::with('latestInspection')->get() as $room) {
            $i = $room->latestInspection;
            if (! $i || ! $i->hasPendingFailure() || filled($i->notes) || filled($i->defects) || ! empty($i->photos)) {
                continue;
            }
            $i->update(['needs_maintenance' => false]);
            $dismissed[] = $room->name;
            AuditLog::record(auth()->id(), 'habitacion.mantencion_descartada', 'Room', $room->id, ['inspection_id' => $i->id, 'needs_maintenance' => true], ['needs_maintenance' => false, 'motivo' => 'falla sin detalle']);
        }

        if ($dismissed) {
            $notices = \App\Models\StaffNotice::where('audience', 'administracion')->where('created_at', '>=', now()->subDays(3))
                ->where(function ($q) use ($dismissed) {
                    foreach ($dismissed as $name) {
                        $q->orWhere('body', 'like', $name.' necesita mantención. %');
                    }
                })->get();
            \App\Models\StaffNoticeRead::whereIn('staff_notice_id', $notices->pluck('id'))->delete();
            \App\Models\StaffNotice::whereIn('id', $notices->pluck('id'))->delete();
        }

        return redirect()->route('rooms.inspections.panel')->with('status', count($dismissed) ? 'Se quitaron de Mantención '.count($dismissed).' Playrooms sin detalle de falla.' : 'No había Playrooms con falla sin detalle.');
    }

    /**
     * Foto de una inspección. Se sirve detrás del login (no hay enlace
     * público a storage): son fotos del interior de los Playrooms.
     */
    public function photo(RoomInspection $inspection, int $index): Response|StreamedResponse
    {
        $ref = $inspection->photos[$index] ?? null;
        abort_unless($ref, 404);

        if (str_starts_with($ref, InspectionPhoto::PREFIX)) {
            $photo = InspectionPhoto::where('room_inspection_id', $inspection->id)->find((int) substr($ref, strlen(InspectionPhoto::PREFIX)));
            abort_unless($photo, 404);
            return response($photo->contents(), 200, ['Content-Type' => $photo->mime, 'Cache-Control' => 'private, max-age=86400']);
        }

        // Fotos antiguas que todavía están en el disco (antes de pasarlas a la base de datos).
        abort_unless(Storage::disk('public')->exists($ref), 404);

        return Storage::disk('public')->response($ref, null, ['Cache-Control' => 'private, max-age=86400']);
    }
}
