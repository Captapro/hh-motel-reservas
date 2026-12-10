<?php

namespace App\Http\Middleware;

use App\Support\AccessSections;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSectionAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $section = AccessSections::forRoute($request->route()?->getName());

        if ($section && $request->user() && ! $request->user()->canAccess($section)) {
            abort(403, 'Tu perfil no tiene acceso a esta sección.');
        }

        // Operaciones para el anfitrión: solo Mucamas en turno, Mantención y Ronda de turno.
        // La entrada a Operaciones (Aseo del día) lo lleva a Mucamas en turno.
        $name = $request->route()?->getName();
        if ($request->user() && AccessSections::operationsRestricted($request->user()->role, $name)) {
            if ($name === 'aseo.daily' && $request->isMethod('GET') && ! $request->expectsJson()) {
                return redirect()->route(AccessSections::RECEPTION_OPERATIONS_HOME);
            }
            abort(403, 'Tu perfil no tiene acceso a esta parte de Operaciones.');
        }

        return $next($request);
    }
}
