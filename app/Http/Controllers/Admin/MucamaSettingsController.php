<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OperationalSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Ajustes del aseo de mucamas que solo revisa y cambia soporte. */
class MucamaSettingsController extends Controller
{
    public function edit(): View
    {
        return view('admin.mucama-settings.edit', ['setting' => OperationalSetting::current()->refresh()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $setting = OperationalSetting::current()->refresh();
        $old = ['aseo_needs_reception_confirm' => (bool) $setting->aseo_needs_reception_confirm];
        $setting->update(['aseo_needs_reception_confirm' => $request->boolean('aseo_needs_reception_confirm')]);
        AuditLog::record(auth()->id(), 'ajuste.aseo_confirmacion_recepcion', 'OperationalSetting', $setting->id, $old, ['aseo_needs_reception_confirm' => (bool) $setting->aseo_needs_reception_confirm]);

        return redirect()->route('admin.mucama_settings.edit')->with('status', 'Ajuste guardado.');
    }
}
