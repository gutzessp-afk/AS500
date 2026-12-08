<?php

use App\Planos\DespieceAutomatico;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Despiece automático de todos los planos (en segundo plano, con el proceso de fondo de ./iniciar.sh)
Artisan::command('sula:despiece-auto {--pausar : Detiene la fila después del plano en curso}', function () {
    if ($this->option('pausar')) {
        DespieceAutomatico::pausar();
        $this->info('Despiece automático en pausa.');

        return;
    }
    DespieceAutomatico::activar();
    $this->info('Despiece automático prendido: '.DespieceAutomatico::pendientes().' planos en la fila.');
    $this->line('Lo procesa el proceso de fondo (./iniciar.sh). Pausa con: php artisan sula:despiece-auto --pausar');
})->purpose('Saca el despiece de todos los planos que no tienen, uno por uno');
