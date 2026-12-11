<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\OperationalSetting;
use App\Services\Booking\ForgottenCloseGuard;
use App\Services\Booking\PendingCheckInGuard;
use App\Services\Payments\MachineChargeGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ForgottenCloseSettingController extends Controller
{
    public function edit(): View
    {
        $ready = ForgottenCloseGuard::ready();

        return view('admin.forgotten-close.edit', [
            'ready' => $ready,
            'machineReady' => MachineChargeGuard::ready(),
            'checkinReady' => PendingCheckInGuard::ready(),
            'checkinOverdue' => PendingCheckInGuard::overdue(),
            'setting' => $ready ? OperationalSetting::current() : null,
            'overdue' => ForgottenCloseGuard::overdue(),
            'released' => $ready ? Booking::with(['room', 'customer'])->whereNotNull('close_released_at')->orderByDesc('close_released_at')->limit(15)->get() : collect(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'close_block_tolerance_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        $validated['close_block_enabled'] = $request->boolean('close_block_enabled');
        $fields = ['close_block_enabled', 'close_block_tolerance_minutes'];

        $setting = OperationalSetting::current();
        if (MachineChargeGuard::ready()) {
            $validated += $request->validate(['machine_block_minutes' => ['required', 'integer', 'min:1', 'max:120']]);
            $validated['machine_block_enabled'] = $request->boolean('machine_block_enabled');
            // Al volver a encenderlo, lo cobrado mientras estuvo apagado no bloquea.
            if ($validated['machine_block_enabled'] && ! $setting->machine_block_enabled) {
                $validated['machine_block_since'] = now();
            }
            $fields = [...$fields, 'machine_block_enabled', 'machine_block_minutes', 'machine_block_since'];
        }
        if (PendingCheckInGuard::ready()) {
            $validated += $request->validate(['checkin_block_minutes' => ['required', 'integer', 'min:1', 'max:120']]);
            $validated['checkin_block_enabled'] = $request->boolean('checkin_block_enabled');
            // Al volver a encenderlo, lo creado mientras estuvo apagado no bloquea.
            if ($validated['checkin_block_enabled'] && ! $setting->checkin_block_enabled) {
                $validated['checkin_block_since'] = now();
            }
            $fields = [...$fields, 'checkin_block_enabled', 'checkin_block_minutes', 'checkin_block_since'];
        }
        $old = $setting->only($fields);
        $setting->update($validated);
        MachineChargeGuard::forget();
        AuditLog::record($request->user()->id, 'cierres_olvidados.reglas', 'OperationalSetting', $setting->id, $old, $setting->fresh()->only($fields));

        return redirect()->route('admin.forgotten_close.edit')->with('status', 'Regla de cierres guardada.');
    }
}
