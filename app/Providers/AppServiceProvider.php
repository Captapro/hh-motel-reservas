<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Un cobro recién anotado debe dejar de bloquear al tiro, sin esperar el minuto de caché.
        $forget = fn () => \App\Services\Payments\MachineChargeGuard::forget();
        \App\Models\Payment::saved($forget);
        \App\Models\Payment::deleted($forget);
        \App\Models\CounterSale::saved($forget);
    }
}
