<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Services\Booking\PendingCheckInGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pantalla de "ingresos sin check-in": lo que recepción tiene que resolver
 * (hacer el check-in, o cancelar si el cliente no entró) para poder seguir
 * creando reservas o vendiendo. El administrador puede liberar un caso puntual
 * con un motivo.
 */
class PendingCheckInController extends Controller
{
    public function index(): View
    {
        return view('checkin.pending', [
            'overdue' => PendingCheckInGuard::overdue(),
            'soon' => PendingCheckInGuard::soon(),
            'minutes' => PendingCheckInGuard::minutes(),
        ]);
    }

    public function release(Request $request, string $code): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Escribe el motivo para liberar este ingreso.',
            'reason.min' => 'El motivo es muy corto: cuenta qué pasó.',
        ]);

        $booking = Booking::where('code', $code)->firstOrFail();
        $fields = ['checkin_released_at', 'checkin_released_by', 'checkin_release_reason'];
        $old = $booking->only($fields);
        $booking->update([
            'checkin_released_at' => now(),
            'checkin_released_by' => $request->user()->id,
            'checkin_release_reason' => $validated['reason'],
        ]);
        AuditLog::record($request->user()->id, 'checkin_pendiente.liberar', 'Booking', $booking->id, $old, $booking->only($fields));

        return redirect()->route('checkin.pending')->with('status', 'Liberada: '.$booking->code.' ya no bloquea. Quedó registrado el motivo.');
    }
}
