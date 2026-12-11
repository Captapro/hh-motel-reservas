<?php

namespace App\Http\Middleware;

use App\Services\Booking\PendingCheckInGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si hay un ingreso presencial creado que lleva más del margen sin check-in,
 * recepción no puede crear otra reserva ni vender hasta hacerlo. Los
 * administradores no se bloquean. Siempre comparte los avisos para la barra
 * superior.
 */
class EnsureWalkInsCheckedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        view()->share('checkinOverdue', collect());
        view()->share('checkinSoon', collect());

        $user = $request->user();
        $route = $request->route();

        if (! $user || ! $route || ! ($user->isRecepcion() || $user->isAdministrador())
            || ! in_array('auth', $route->gatherMiddleware(), true)
            || $request->routeIs('checkin.*', 'stays.*', 'shift.*', 'logout', 'help.ask')
            || ($request->expectsJson() && ! $request->routeIs(...PendingCheckInGuard::BLOCKED_ROUTES))) {
            return $next($request);
        }

        $overdue = PendingCheckInGuard::overdue();
        view()->share('checkinOverdue', $overdue);
        view()->share('checkinSoon', PendingCheckInGuard::soon());

        if ($overdue->isNotEmpty() && $user->isRecepcion()
            && ! $request->session()->get(ApplyHostView::SESSION_KEY)
            && $request->routeIs(...PendingCheckInGuard::BLOCKED_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Hay un ingreso sin check-in: hazlo primero.'], 409)
                : redirect()->route('checkin.pending');
        }

        return $next($request);
    }
}
