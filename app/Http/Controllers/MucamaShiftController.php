<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Staff;
use App\Models\StaffShiftLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «Iniciar turno» y «Terminar turno» del panel de la mucama: los dos exigen
 * escanear el QR general de mucamas (el mismo de «inicio de ronda»), así que
 * hay que estar físicamente donde está pegado.
 */
class MucamaShiftController extends Controller
{
    public const SCAN_SECONDS = 300;

    public function scan(Request $request, string $accion): View
    {
        return view('rooms.qr-mucama-scan', [
            'title' => $accion === 'iniciar' ? 'Iniciar turno' : 'Terminar turno',
            'subtitle' => 'Escanea el código QR general de mucamas (el de inicio de ronda) para '.$accion.' tu turno.',
            'expectPattern' => '^/qr/mucamas/?$',
            'expectId' => null,
            'wrongText' => '',
            'confirmUrl' => route('mucamas.shift.scan.confirm'),
            'formAction' => route($accion === 'iniciar' ? 'mucamas.shift.start' : 'mucamas.shift.end'),
        ]);
    }

    public function confirmScan(Request $request): JsonResponse
    {
        $request->session()->put('mucama_shift_qr_at', now()->timestamp);

        return response()->json(['ok' => true]);
    }

    public function start(Request $request): RedirectResponse
    {
        $mucama = $this->mucama($request);
        if (! $this->scanned($request)) {
            return redirect()->route('mucamas.shift.scan', 'iniciar')->withErrors(['turno' => 'Escanea el QR de inicio de ronda para iniciar tu turno.']);
        }
        $request->session()->forget('mucama_shift_qr_at');

        if (! $mucama->openShiftLog()) {
            $log = StaffShiftLog::create(['staff_id' => $mucama->id, 'started_at' => now()]);
            AuditLog::record(null, 'turno.iniciado_con_qr', 'StaffShiftLog', $log->id, null, ['staff_id' => $mucama->id, 'staff_name' => $mucama->name]);
        }

        return redirect()->route('rooms.qr.mucama_panel')->with('status', 'Turno iniciado. ¡Buen turno, '.$mucama->name.'!');
    }

    public function end(Request $request): RedirectResponse
    {
        $mucama = $this->mucama($request);
        $log = $mucama->openShiftLog();
        if (! $log) {
            return redirect()->route('rooms.qr.mucama_panel')->withErrors(['turno' => 'No tienes un turno abierto.']);
        }
        if (! $this->scanned($request)) {
            return redirect()->route('mucamas.shift.scan', 'terminar')->withErrors(['turno' => 'Escanea el QR de inicio de ronda para terminar tu turno.']);
        }
        if (\App\Models\RoomCleaning::where('staff_id', $mucama->id)->whereNull('finished_at')->exists()) {
            return redirect()->route('rooms.qr.mucama_panel')->withErrors(['turno' => 'Primero termina el aseo que tienes abierto.']);
        }
        $request->session()->forget('mucama_shift_qr_at');

        $log->update(['ended_at' => now()]);
        AuditLog::record(null, 'turno.terminado_con_qr', 'StaffShiftLog', $log->id, null, ['staff_id' => $mucama->id, 'staff_name' => $mucama->name]);

        return redirect()->route('rooms.qr.mucama_panel')->with('status', 'Turno terminado. ¡Gracias, '.$mucama->name.'!');
    }

    private function scanned(Request $request): bool
    {
        $at = $request->session()->get('mucama_shift_qr_at');

        return $at && (now()->timestamp - $at) <= self::SCAN_SECONDS;
    }

    private function mucama(Request $request): Staff
    {
        return $request->attributes->get('mucama');
    }
}
