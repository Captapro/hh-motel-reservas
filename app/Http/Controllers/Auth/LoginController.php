<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginEvent;
use App\Models\StaffShiftLog;
use App\Models\User;
use App\Support\LoginLockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Bloqueo por cuenta, además del límite por conexión de la ruta.
        if ($blocked = LoginLockout::blocked('cuenta', $credentials['email'])) {
            return back()->withErrors(['email' => $blocked])->onlyInput('email');
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            LoginLockout::fail('cuenta', $credentials['email']);
            LoginEvent::note($request, 'fallido', User::where('email', $credentials['email'])->first(), $credentials['email']);

            return back()->withErrors(['email' => 'Datos incorrectos.'])->onlyInput('email');
        }

        if (! Auth::user()->is_active) {
            LoginEvent::note($request, 'desactivada', Auth::user());
            Auth::logout();

            return back()->withErrors(['email' => 'Esta cuenta está desactivada.'])->onlyInput('email');
        }

        LoginLockout::clear('cuenta', $credentials['email']);
        $request->session()->regenerate();

        // Mismo registro real de entrada/salida que ya tienen las mucamas
        // (StaffShiftLog) -- un login = un turno, no uno por cada vez que
        // vuelve a entrar sin haber cerrado sesión antes.
        $user = Auth::user();
        if (! $user->openShiftLog()) {
            StaffShiftLog::create(['user_id' => $user->id, 'started_at' => now()]);
        }
        LoginEvent::note($request, 'ok', $user);

        return redirect()->intended(route($user->homeRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        if ($pending = $this->pendingCount($request)) {
            return redirect()->route($pending)->with('status', $pending === 'shift.receive'
                ? 'Dejaste pendiente el conteo de entrada: hazlo antes de salir.'
                : 'Para salir, primero entrega el turno: cuenta productos y efectivo.');
        }

        Auth::user()?->openShiftLog()?->update(['ended_at' => now()]);
        if (Auth::user()) {
            LoginEvent::note($request, 'salida', Auth::user());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /** Si recepción debe un conteo antes de salir, la pantalla donde se hace; si no, null. */
    private function pendingCount(Request $request): ?string
    {
        $user = $request->user();
        if (! $user?->isRecepcion()
            || $request->session()->get(\App\Http\Middleware\ApplyHostView::SESSION_KEY)
            || $request->session()->get(\App\Http\Middleware\RestrictRondaSession::SESSION_KEY)) {
            return null;
        }
        try {
            $log = $user->openShiftLog();
            if (! $log) {
                return null;
            }
            if (app(\App\Services\Shifts\ShiftHandoverService::class)->owesEntryCount($log->id)) {
                return 'shift.receive';
            }

            $kinds = \App\Models\ShiftHandover::where('staff_shift_log_id', $log->id)->pluck('kind');

            return $kinds->contains('recibir') && ! $kinds->contains('entregar') ? 'shift.deliver' : null;
        } catch (\Illuminate\Database\QueryException) {
            return null;
        }
    }
}
