<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OperationalSetting;
use App\Models\ShiftCloseTime;
use App\Models\StaffShiftLog;
use App\Services\Booking\ShiftAutoCloser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Panel de control del cierre automático de turnos: horas de cierre de lunes a domingo y turnos abiertos ahora. */
class ShiftCloseController extends Controller
{
    public function edit(): View
    {
        $rules = ShiftCloseTime::orderBy('close_time')->get()->groupBy('weekday');
        $open = StaffShiftLog::with(['staff', 'user'])->whereNull('ended_at')->orderBy('started_at')->get()
            ->map(fn (StaffShiftLog $log) => ['log' => $log, 'closes_at' => ShiftAutoCloser::closeAt($log->started_at, ShiftCloseTime::all())]);

        return view('admin.shift-close.edit', [
            'days' => ShiftCloseTime::DAYS,
            'times' => collect(ShiftCloseTime::DAYS)->map(fn ($name, $d) => ($rules[$d] ?? collect())->pluck('close_time')->implode(', ')),
            'enabled' => ShiftAutoCloser::enabled(),
            'open' => $open,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rows = [];
        foreach (ShiftCloseTime::DAYS as $day => $name) {
            foreach (preg_split('/[\s,;]+/', (string) $request->input("times.$day"), -1, PREG_SPLIT_NO_EMPTY) as $raw) {
                if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $raw, $m)) {
                    return back()->withInput()->withErrors(['times' => "«{$raw}» ({$name}) no es una hora válida: usa el formato 19:30."]);
                }
                $rows[$day.'|'.sprintf('%02d:%s', $m[1], $m[2])] = ['weekday' => $day, 'close_time' => sprintf('%02d:%s', $m[1], $m[2])];
            }
        }

        ShiftCloseTime::query()->delete();
        foreach ($rows as $row) {
            ShiftCloseTime::create($row);
        }
        $setting = OperationalSetting::current();
        $setting->update(['shifts_auto_close' => $request->boolean('shifts_auto_close')]);
        AuditLog::record(auth()->id(), 'ajuste.cierre_turnos', 'ShiftCloseTime', 0, null, ['shifts_auto_close' => $request->boolean('shifts_auto_close'), 'horas' => count($rows)]);

        return redirect()->route('admin.shift_close.edit')->with('status', 'Cierre de turnos guardado.');
    }

    /** Cierra a mano un turno abierto ahora mismo. */
    public function closeNow(StaffShiftLog $log): RedirectResponse
    {
        if (! $log->ended_at) {
            $log->update(['ended_at' => now()]);
            AuditLog::record(auth()->id(), 'turno.cierre_manual', 'StaffShiftLog', $log->id, null, ['staff_id' => $log->staff_id, 'user_id' => $log->user_id]);
        }

        return redirect()->route('admin.shift_close.edit')->with('status', 'Turno cerrado.');
    }
}
