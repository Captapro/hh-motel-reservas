<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Booking\ForgottenCloseGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pantalla de "estadías sin cerrar": lo que recepción tiene que cerrar para
 * poder seguir creando reservas, haciendo check-in o vendiendo. El
 * administrador puede liberar un caso puntual con un motivo.
 */
class PendingCloseController extends Controller
{
    public function index(): View
    {
        return view('stays.pending', [
            'overdue' => ForgottenCloseGuard::overdue(),
            'soon' => ForgottenCloseGuard::soon(),
            'tolerance' => ForgottenCloseGuard::tolerance(),
        ]);
    }

    public function release(Request $request, string $code): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Escribe el motivo para liberar esta estadía.',
            'reason.min' => 'El motivo es muy corto: cuenta qué pasó.',
        ]);

        $booking = Booking::where('code', $code)->firstOrFail();
        $old = $booking->only(['close_released_at', 'close_released_by', 'close_release_reason']);
        $booking->update([
            'close_released_at' => now(),
            'close_released_by' => $request->user()->id,
            'close_release_reason' => $validated['reason'],
        ]);
        AuditLog::record($request->user()->id, 'cierre_pendiente.liberar', 'Booking', $booking->id, $old, $booking->only(['close_released_at', 'close_released_by', 'close_release_reason']));

        return redirect()->route('stays.pending')->with('status', 'Liberada: '.$booking->code.' ya no bloquea. Quedó registrado el motivo.');
    }
}
