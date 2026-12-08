<?php

namespace App\Providers;

use App\Support\DetectorConexionPerdida;
use Illuminate\Contracts\Database\LostConnectionDetector;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Conexión persistente a Neon: reconocer más mensajes de "conexión perdida" para reconectar solo
        $this->app->singleton(LostConnectionDetector::class, DetectorConexionPerdida::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
