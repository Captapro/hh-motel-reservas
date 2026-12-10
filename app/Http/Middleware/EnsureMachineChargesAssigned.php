<?php

namespace App\Http\Middleware;

use App\Services\Payments\MachineChargeGuard;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si la máquina tiene un cobro que nadie registró y ya pasó el margen,
 * recepción no puede crear reservas ni hacer check-in hasta anotarlo en su
 * reserva o venta suelta. Administradores no se bloquean. Siempre comparte
 * los avisos para la barra superior.
 */
class EnsureMachineChargesAssigned
{
    public function __construct(private readonly MachineChargeGuard $guard) {}

    public function handle(Request $request, Closure $next): Response
    {
        view()->share('machineOverdue', collect());
        view()->share('machineSoon', collect());

        $user = $request->user();
        $route = $request->route();

        // Solo recepción y administración la ven; las respuestas JSON de fondo no pagan la consulta.
        if (! $user || ! $route || ! ($user->isRecepcion() || $user->isAdministrador())
            || ! in_array('auth', $route->gatherMiddleware(), true)
            || $request->routeIs('machine.*', 'stays.*', 'shift.*', 'logout', 'help.ask')
            || ($request->expectsJson() && ! $request->routeIs(...MachineChargeGuard::BLOCKED_ROUTES))) {
            return $next($request);
        }

        $overdue = $this->guard->overdue();
        view()->share('machineOverdue', $overdue);
        view()->share('machineSoon', $this->guard->soon());

        if ($overdue->isNotEmpty() && $user->isRecepcion()
            && ! $request->session()->get(ApplyHostView::SESSION_KEY)
            && $request->routeIs(...MachineChargeGuard::BLOCKED_ROUTES)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Hay cobros de la máquina sin registrar: anótalos primero.'], 409)
                : redirect()->route('machine.pending');
        }

        return $next($request);
    }
}
