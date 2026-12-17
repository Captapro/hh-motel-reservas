<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CleaningPhoto;
use App\Models\Room;
use App\Models\RoomCleaning;
use App\Models\ShiftNote;
use App\Models\Staff;
use App\Models\SupplyShortage;
use App\Services\Booking\AseoAutoConfirm;
use App\Services\Booking\InspectionPhotoStore;
use App\Services\Notifications\AdminPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lo que la mucama hace desde su panel: empezar y terminar aseos, y dejar novedades. */
class MucamaWorkController extends Controller
{
    /** Cuánto vale un escaneo del QR de la puerta para empezar o terminar un aseo. */
    public const SCAN_SECONDS = 300;

    /** Cámara que pide escanear el QR de la puerta de ESTE Playroom antes de empezar o terminar. */
    public function scan(Request $request, Room $room, string $accion): View
    {
        return view('rooms.qr-mucama-scan', [
            'title' => ($accion === 'empezar' ? 'Empezar' : 'Terminar').' aseo · '.$room->name,
            'subtitle' => 'Escanea el código QR pegado en la puerta de <strong>'.e($room->name).'</strong> para '.$accion.' el aseo.',
            'expectPattern' => '^/qr/habitacion/(\\d+)$',
            'expectId' => (string) $room->id,
            'wrongText' => 'Ese es el QR de otro Playroom. Busca el de '.$room->name.'.',
            'confirmUrl' => route('mucamas.work.scan.confirm', $room),
            'formAction' => route($accion === 'empezar' ? 'mucamas.work.start' : 'mucamas.work.finish', $room),
            'withReport' => $accion === 'terminar',
        ]);
    }

    /** Marca en la sesión que esta mucama escaneó el QR de esta puerta hace un momento. */
    public function confirmScan(Request $request, Room $room): JsonResponse
    {
        $request->session()->put('mucama_qr_at.'.$room->id, now()->timestamp);
        $mucama = $this->mucama($request);
        AuditLog::record(null, 'aseo.escaneo_qr', 'Room', $room->id, null, ['staff_id' => $mucama->id, 'staff_name' => $mucama->name]);
        // Igual que abrir el QR con la cámara del teléfono: queda como su último Playroom
        // (tarjeta «Mucamas en turno») y suma una parada a su recorrido si cambió de pieza.
        if ($mucama->last_qr_room_id !== $room->id) {
            AuditLog::record(null, 'habitacion.qr_visita', 'Room', $room->id, null, ['staff_id' => $mucama->id, 'staff_name' => $mucama->name]);
        }
        $mucama->update(['last_qr_room_id' => $room->id, 'last_qr_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public static function hasScanned(Request $request, Room $room): bool
    {
        $at = $request->session()->get('mucama_qr_at.'.$room->id);

        return $at && (now()->timestamp - $at) <= self::SCAN_SECONDS;
    }

    public function start(Request $request, Room $room): RedirectResponse
    {
        $mucama = $this->mucama($request);
        $panel = redirect()->route('rooms.qr.mucama_panel');

        if (! self::hasScanned($request, $room)) {
            return redirect()->route('mucamas.work.scan', [$room, 'empezar'])->withErrors(['aseo' => 'Escanea el QR de la puerta de '.$room->name.' para empezar.']);
        }
        if ($room->operational_status !== 'aseo' || $room->aseo_reported_at) {
            return $panel->withErrors(['aseo' => $room->name.' ya no está esperando aseo.']);
        }
        if ($open = RoomCleaning::with('room')->where('staff_id', $mucama->id)->whereNull('finished_at')->first()) {
            return $panel->withErrors(['aseo' => 'Primero termina el aseo de '.$open->room->name.'.']);
        }
        if ($other = RoomCleaning::with('staff')->where('room_id', $room->id)->whereNull('finished_at')->first()) {
            return $panel->withErrors(['aseo' => $other->staff->name.' ya está limpiando '.$room->name.'.']);
        }

        RoomCleaning::create(['room_id' => $room->id, 'staff_id' => $mucama->id, 'started_at' => now()]);
        $request->session()->forget('mucama_qr_at.'.$room->id);

        return $panel->with('status', 'Aseo de '.$room->name.' iniciado.');
    }

    public function finish(Request $request, Room $room): RedirectResponse
    {
        $mucama = $this->mucama($request);
        $cleaning = RoomCleaning::where('room_id', $room->id)->where('staff_id', $mucama->id)->whereNull('finished_at')->first();
        $panel = redirect()->route('rooms.qr.mucama_panel');

        if (! $cleaning) {
            return $panel->withErrors(['aseo' => 'No tienes un aseo abierto en '.$room->name.'.']);
        }
        if (! self::hasScanned($request, $room)) {
            return redirect()->route('mucamas.work.scan', [$room, 'terminar'])->withErrors(['aseo' => 'Escanea el QR de la puerta de '.$room->name.' para terminar.']);
        }
        $request->session()->forget('mucama_qr_at.'.$room->id);

        $report = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['image', 'max:12288'],
        ], ['photos.*.image' => 'Una de las fotos no se pudo leer.', 'photos.*.max' => 'Una foto pesa demasiado.']);
        $notes = trim((string) ($report['notes'] ?? ''));

        $cleaning->update(['finished_at' => now()] + ($notes !== '' ? ['notes' => $notes] : []));

        $store = app(InspectionPhotoStore::class);
        foreach ($request->file('photos', []) as $file) {
            [$data, $mime] = $store->compress((string) file_get_contents($file->getRealPath()));
            CleaningPhoto::create(['room_cleaning_id' => $cleaning->id, 'mime' => $mime, 'data' => base64_encode($data), 'size' => strlen($data), 'created_at' => now()]);
        }
        // La nota también va al cuaderno de novedades para que recepción la vea al entrar al turno.
        if ($notes !== '') {
            ShiftNote::create(['staff_id' => $mucama->id, 'category' => 'Playroom', 'body' => 'Aseo de '.$room->name.': '.$notes, 'room_id' => $room->id, 'urgent' => false, 'pending' => false]);
        }

        if ($room->operational_status === 'aseo' && ! $room->aseo_reported_at) {
            $old = $room->only(['aseo_reported_by', 'aseo_reported_at']);
            $room->update(['aseo_reported_by' => $mucama->name, 'aseo_reported_at' => now()]);
            AuditLog::record(null, 'habitacion.aseo_reportado', 'Room', $room->id, $old, [
                ...$room->only(['aseo_reported_by', 'aseo_reported_at']),
                'staff_id' => $mucama->id,
            ]);
        }

        $released = AseoAutoConfirm::releaseIfOff($room, $mucama->name, $mucama->id);

        return $panel->with('status', '¡Listo! Aseo de '.$room->name.' terminado en '.$cleaning->minutes().' min.'.($released ? ' El Playroom ya quedó disponible.' : ' Recepción lo confirma.'));
    }

    public function note(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(ShiftNote::CATEGORIES)],
            'body' => ['required', 'string', 'max:1000'],
            'room_id' => ['nullable', 'exists:rooms,id'],
        ], ['body.required' => 'Escribe la novedad.']);

        ShiftNote::create($validated + [
            'staff_id' => $this->mucama($request)->id,
            'urgent' => $request->boolean('urgent'),
            'pending' => $request->boolean('pending'),
        ]);

        return redirect()->route('rooms.qr.mucama_panel')->with('status', 'Novedad registrada. Recepción la verá.');
    }

    /** «Entendido» de un aviso importante: queda plegado para ella hasta que lo vuelvan a editar. */
    public function acknowledgeNote(Request $request, ShiftNote $note): RedirectResponse
    {
        DB::table('shift_note_staff_reads')->updateOrInsert(
            ['shift_note_id' => $note->id, 'staff_id' => $this->mucama($request)->id],
            ['read_at' => now()],
        );

        return redirect()->route('rooms.qr.mucama_panel');
    }

    /** La mucama da por corregida una falla de mantención que le aparece en su panel. */
    public function resolveMaintenance(Request $request, \App\Models\RoomInspection $inspection): RedirectResponse
    {
        $data = $request->validate(['resolved_note' => ['nullable', 'string', 'max:500']]);
        $mucama = $this->mucama($request);
        $name = $inspection->room->name;
        if (! $inspection->resolve($mucama->name, $data['resolved_note'] ?? null, null, $mucama->id)) {
            return redirect()->route('rooms.qr.mucama_panel')->withErrors(['pin' => 'Esa falla de '.$name.' ya estaba corregida.']);
        }

        // Si quedó corregida es que los insumos aparecieron: no siguen pendientes.
        rescue(fn () => SupplyShortage::pending()->where('room_inspection_id', $inspection->id)
            ->update(['resolved_at' => now(), 'resolved_by' => $mucama->name]), null, false);

        return redirect()->route('rooms.qr.mucama_panel')->with('status', $name.': falla marcada como corregida. Gracias.');
    }

    /** No puede corregir la falla porque faltan insumos: queda en el registro de administración. */
    public function reportShortage(Request $request, \App\Models\RoomInspection $inspection): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*' => [Rule::in(SupplyShortage::SUPPLIES)],
            'other' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $panel = redirect()->route('rooms.qr.mucama_panel');
        $items = array_values(array_filter([...($data['items'] ?? []), trim((string) ($data['other'] ?? ''))]));
        if (! $items) {
            return $panel->withErrors(['supplies' => 'Marca qué insumo falta (o escríbelo en «Otro»).']);
        }
        $room = $inspection->room;
        if ($inspection->resolved_at) {
            return $panel->withErrors(['supplies' => 'Esa falla de '.$room->name.' ya estaba corregida.']);
        }

        $mucama = $this->mucama($request);
        // Un solo aviso abierto por falla: si vuelve a enviar, se actualiza la lista.
        $shortage = SupplyShortage::pending()->firstOrNew(['room_inspection_id' => $inspection->id]);
        $shortage->fill([
            'room_id' => $room->id, 'staff_id' => $mucama->id, 'reported_by' => $mucama->name,
            'items' => $items, 'note' => $data['note'] ?? null,
        ])->save();
        AuditLog::record(null, 'insumos.faltantes', 'SupplyShortage', $shortage->id, null, ['staff_id' => $mucama->id, 'items' => $items]);
        AdminPush::send('Faltan insumos en '.$room->name, $mucama->name.': '.$shortage->summary());

        return $panel->with('status', $room->name.': avisado a administración que faltan insumos.');
    }

    private function mucama(Request $request): Staff
    {
        return $request->attributes->get('mucama');
    }
}
