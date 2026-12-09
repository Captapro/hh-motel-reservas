<?php

namespace App\Http\Middleware;

use App\Services\Booking\ForgottenCloseGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si hay estadías con la salida vencida sin cerrar (pasada la tolerancia),
 * recepción no puede crear reservas, hacer check-in ni vender hasta cerrarlas.
 * Administradores no se bloquean. Siempre comparte los avisos para la barra
 * superior.
 */
class EnsureStaysClosed
{
    public function handle(Request $request, Closure $next): Response
    {
        view()->share('closeOverdue', collect());
        view()->share('closeSoon', collect());

        $user = $request->user();
        $route = $request->route();

        if (! $user || ! $route || $user->role === 'contador'
            || ! in_array('auth', $route->gatherMiddleware(), true)
            || $request->routeIs('stays.*', 'shift.*', 'logout', 'help.ask')) {
            return $next($request);
        }

        $overdue = ForgottenCloseGuard::overdue();
        view()->share('closeOverdue', $overdue);
        view()->share('closeSoon', ForgottenCloseGuard::soon());

        if ($overdue->isNotEmpty() && $user->isRecepcion()
            && ! $request->session()->get(ApplyHostView::SESSION_KEY)
            && $request->routeIs(...ForgottenCloseGuard::BLOCKED_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Hay estadías sin cerrar: ciérralas primero.'], 409)
                : redirect()->route('stays.pending');
        }

        return $next($request);
    }
}
