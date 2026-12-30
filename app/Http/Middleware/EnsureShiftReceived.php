<?php

namespace App\Http\Middleware;

use App\Models\ShiftHandover;
use App\Models\StaffShiftLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El anfitrión no puede trabajar hasta recibir su turno: contar los
 * productos (ShiftHandoverController). Un turno = un StaffShiftLog;
 * si la sesión sigue abierta de un día para otro y el turno anterior ya se
 * cerró solo, parte uno nuevo y tiene que volver a recibir.
 * Si hay gente esperando puede dejar el conteo para después: trabaja normal y la
 * barra de arriba le recuerda que le falta, pero no puede cerrar sin contar.
 */
class EnsureShiftReceived
{
    /** El turno (StaffShiftLog) con que se trabaja en esta sesión. */
    public const SESSION_KEY = 'shift_log_id';

    public function handle(Request $request, Closure $next): Response
    {
        view()->share('shiftReceivePending', false);
        view()->share('shiftClosing', null);
        view()->share('shiftRound', null);
        $user = $request->user();
        $route = $request->route();

        // En la vista de anfitrión de soporte no hay turno real que recibir.
        if ($request->session()->get(ApplyHostView::SESSION_KEY) || $request->session()->get(RestrictRondaSession::SESSION_KEY) || ! $user?->isRecepcion() || ! $route
            || ! in_array('auth', $route->gatherMiddleware(), true)
            || $request->routeIs('shift.*', 'logout', 'help.ask')) {
            return $next($request);
        }

        try {
            // Si el turno con que se trabajaba en esta sesión se cerró sin entregarlo
            // (cierre automático a la hora fijada, «Cerrar ahora» del administrador o
            // el tope de horas), la sesión se cierra: el siguiente entra con su usuario
            // y recibe su turno. Así el sistema nunca amanece con alguien adentro.
            $sessionLog = $request->session()->get(self::SESSION_KEY);
            if ($sessionLog && ! $user->openShiftLog()) {
                $ended = StaffShiftLog::where('user_id', $user->id)->find($sessionLog)?->ended_at;
                if ($ended) {
                    return $this->closeSession($request, $ended);
                }
            }
            $log = $user->openShiftLog() ?? StaffShiftLog::create(['user_id' => $user->id, 'started_at' => now()]);
            $request->session()->put(self::SESSION_KEY, $log->id);
            $received = ShiftHandover::where('staff_shift_log_id', $log->id)->where('kind', 'recibir')->exists();
        } catch (\Illuminate\Database\QueryException $e) {
            // Sin las tablas de turnos (migración pendiente) no se bloquea el trabajo.
            return $next($request);
        }

        // Cerca de la hora de cierre: aviso arriba con cuánto le queda para entregar el turno.
        try {
            view()->share('shiftClosing', \App\Services\Booking\ShiftAutoCloser::closingNotice($log));
        } catch (\Illuminate\Database\QueryException) {
        }

        if (! $received && (int) $request->session()->get('shift_receive_later') === $log->id) {
            view()->share('shiftReceivePending', true);

            return $next($request);
        }

        // Turno recibido: aviso fijo arriba hasta que termine la ronda de este turno.
        if ($received && ! $request->expectsJson()) {
            try {
                $progress = app(\App\Services\Shifts\ShiftRoundService::class)->progress($log);
                if ($progress && $progress['total'] > 0 && $progress['done'] < $progress['total']) {
                    view()->share('shiftRound', $progress);
                }
            } catch (\Illuminate\Database\QueryException) {
            }
        }

        if (! $received) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Primero recibe tu turno.'], 409)
                : redirect()->route('shift.receive');
        }

        return $next($request);
    }

    private function closeSession(Request $request, \Carbon\CarbonInterface $ended): Response
    {
        $user = $request->user();
        \App\Models\AuditLog::record($user->id, 'turno.sesion_cerrada', 'User', $user->id, null, ['turno_cerrado' => $ended->toIso8601String()]);
        \Illuminate\Support\Facades\Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $message = 'Tu turno se cerró a las '.$ended->copy()->timezone('America/Santiago')->format('H:i').' sin entregarlo. Entra con tu usuario para recibir el turno.';

        return $request->expectsJson()
            ? response()->json(['message' => $message], 401)
            : redirect()->route('login')->with('status', $message);
    }
}
