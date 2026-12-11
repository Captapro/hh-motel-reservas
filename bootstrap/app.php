<?php

use App\Http\Middleware\ApplyHostView;
use App\Http\Middleware\EnsureAiAccess;
use App\Http\Middleware\EnsureMucamaSession;
use App\Http\Middleware\EnsureSectionAccess;
use App\Http\Middleware\EnsureShiftReceived;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RestrictContador;
use App\Http\Middleware\RestrictRondaSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de Render (y cualquier proxy/balanceador), Laravel recibe
        // la conexión interna como HTTP plano -- sin confiar en el proxy,
        // genera todos los links (assets, formularios) con http:// aunque
        // el visitante haya entrado por https://, y el navegador bloquea
        // esos recursos como "Mixed Content".
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'mucama' => EnsureMucamaSession::class,
            'section' => EnsureSectionAccess::class,
            'ai' => EnsureAiAccess::class,
        ]);

        // Global (no solo en rutas 'auth'): así una cuenta desactivada a
        // mitad de sesión pierde el acceso en el siguiente click, sin
        // depender de que cada grupo de rutas la incluya a mano.
        $middleware->web(append: [EnsureUserIsActive::class, ApplyHostView::class, RestrictRondaSession::class, RestrictContador::class, EnsureShiftReceived::class, \App\Http\Middleware\EnsureStaysClosed::class, \App\Http\Middleware\EnsureMachineChargesAssigned::class, \App\Http\Middleware\EnsureWalkInsCheckedIn::class]);

        // La ronda tiene su propio ingreso con nombre y PIN.
        $middleware->redirectGuestsTo(fn (Request $request) => route($request->routeIs('shift_round.*') ? 'ronda.login' : 'login'));

        // Mercado Pago avisa los pagos con un POST sin sesión ni token CSRF;
        // se valida con la firma del aviso (MercadoPagoController::webhook).
        // Cookies que crea el píxel de Meta en el navegador: no van cifradas por Laravel.
        $middleware->encryptCookies(except: ['_fbp', '_fbc']);

        $middleware->validateCsrfTokens(except: ['webhooks/mercadopago', 'webhooks/ghl/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
