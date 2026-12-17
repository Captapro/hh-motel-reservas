<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SupplyShortage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Registro de insumos faltantes que reportan las mucamas (administración y soporte). */
class SupplyShortageController extends Controller
{
    public function index(): View
    {
        return view('aseo.supplies', [
            'pending' => SupplyShortage::with('room')->pending()->oldest()->get(),
            'resolved' => SupplyShortage::with('room')->whereNotNull('resolved_at')->where('resolved_at', '>=', now()->subDays(30))->latest('resolved_at')->get(),
        ]);
    }

    public function resolve(Request $request, SupplyShortage $shortage): RedirectResponse
    {
        if (! $shortage->resolved_at) {
            $shortage->update(['resolved_at' => now(), 'resolved_by' => $request->user()->name]);
            AuditLog::record($request->user()->id, 'insumos.repuestos', 'SupplyShortage', $shortage->id, null, ['items' => $shortage->items]);
        }

        return back()->with('status', $shortage->room->name.': insumos marcados como repuestos.');
    }
}
