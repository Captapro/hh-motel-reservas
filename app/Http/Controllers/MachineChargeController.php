<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\MachineChargeRelease;
use App\Services\Payments\MachineChargeGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Pantalla de "cobros de la máquina sin registrar": cada cobro con las
 * estadías que estaban en curso a esa hora, para anotarlo en la que
 * corresponde (o como venta suelta). El administrador puede liberar un cobro
 * puntual con un motivo.
 */
class MachineChargeController extends Controller
{
    public function index(MachineChargeGuard $guard): View
    {
        // Al entrar se lee de nuevo: lo recién anotado deja de aparecer al tiro.
        MachineChargeGuard::forget();
        $overdue = $guard->overdue();
        $soon = $guard->soon();

        return view('machine.pending', [
            'overdue' => $overdue->map(fn (array $c) => $c + ['stays' => $this->staysAt($c['at'])]),
            'soon' => $soon->map(fn (array $c) => $c + ['stays' => $this->staysAt($c['at'])]),
            'minutes' => MachineChargeGuard::minutes(),
        ]);
    }

    public function release(Request $request, string $id, MachineChargeGuard $guard): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Escribe el motivo para liberar este cobro.',
            'reason.min' => 'El motivo es muy corto: cuenta qué pasó.',
        ]);

        MachineChargeGuard::forget();
        $charge = $guard->overdue()->concat($guard->soon())->firstWhere('id', $id);
        abort_unless($charge, 404);

        $release = MachineChargeRelease::create([
            'mp_payment_id' => $id,
            'amount' => $charge['amount'],
            'charged_at' => $charge['at'],
            'reason' => $validated['reason'],
            'released_by' => $request->user()->id,
        ]);
        AuditLog::record($request->user()->id, 'cobro_maquina.liberar', 'MachineChargeRelease', $release->id, null,
            ['operacion_mp' => $id, 'monto' => $charge['amount'], 'motivo' => $validated['reason']]);
        MachineChargeGuard::forget();

        return redirect()->route('machine.pending')->with('status', 'Liberado: el cobro de $'.number_format($charge['amount'], 0, ',', '.').' ya no bloquea. Quedó registrado el motivo.');
    }

    /** Estadías que estaban en curso cuando se hizo el cobro: lo más probable es que sea de una de ellas. */
    private function staysAt(Carbon $at)
    {
        return Booking::with(['room:id,name', 'customer:id,name'])
            ->whereNotNull('checked_in_at')
            ->whereNotIn('booking_status', ['CANCELADA', 'EXPIRADA', 'NO_SHOW'])
            ->where('starts_at', '<=', $at->copy()->addMinutes(30))
            ->where('starts_at', '>=', $at->copy()->subHours(26))
            ->where(fn ($q) => $q->whereNull('checked_out_at')->orWhere('checked_out_at', '>=', $at->copy()->subMinutes(60)))
            ->orderBy('starts_at')
            ->limit(12)
            ->get();
    }
}
