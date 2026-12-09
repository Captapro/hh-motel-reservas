<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\OperationalSetting;
use App\Services\Booking\ForgottenCloseGuard;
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

        $setting = OperationalSetting::current();
        $old = $setting->only(['close_block_enabled', 'close_block_tolerance_minutes']);
        $setting->update($validated);
        AuditLog::record($request->user()->id, 'cierres_olvidados.reglas', 'OperationalSetting', $setting->id, $old, $setting->fresh()->only(['close_block_enabled', 'close_block_tolerance_minutes']));

        return redirect()->route('admin.forgotten_close.edit')->with('status', 'Regla de cierres guardada.');
    }
}
