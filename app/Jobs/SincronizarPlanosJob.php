<?php

namespace App\Jobs;

use App\Planos\Fuentes\Fuente;
use App\Planos\Sincronizador;
use App\Support\Journal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * "Actualizar desde Drive" en el proceso de fondo (lo mismo que php artisan sula:planos).
 * Así la pantalla no se queda trabada mientras se leen las ~1,100 carpetas y PDFs de Drive.
 * Solo lee Drive y escribe en las tablas carpetas/planos: en Drive no cambia nada.
 *
 * El estado vive en la caché ('planos:sync'): las pantallas lo leen sin consultar la base.
 */
class SincronizarPlanosJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public int $tries = 1;

    public const LLAVE = 'planos:sync';

    /** Manda el trabajo a la fila, salvo que ya haya uno esperando o corriendo. */
    public static function pedir(): bool
    {
        $estado = self::estado();
        if (in_array($estado['estado'] ?? null, ['EN_COLA', 'CORRIENDO'], true)
            && Carbon::parse($estado['desde'])->diffInMinutes(now()) < 20) {
            return false;
        }
        self::marcar('EN_COLA', 'En la fila: el proceso de fondo lo toma en unos segundos.');
        dispatch(new self);

        return true;
    }

    /** ['estado' => EN_COLA|CORRIENDO|LISTO|ERROR, 'mensaje' => …, 'desde' => fecha ISO] o []. */
    public static function estado(): array
    {
        return Cache::get(self::LLAVE, []);
    }

    public function handle(): void
    {
        Journal::firmar('sincronizar-planos');
        $candado = Cache::lock('sincronizar-planos', $this->timeout + 60);
        if (! $candado->get()) {
            return;
        }
        try {
            self::marcar('CORRIENDO', 'Leyendo carpetas y PDFs de Drive…');
            $r = Sincronizador::sincronizar(Fuente::actual());
            self::marcar('LISTO', "Listo: {$r['carpetas']} carpetas y {$r['total']} PDFs revisados · {$r['nuevos']} nuevos · {$r['actualizados']} actualizados · {$r['retirados']} retirados.");
        } catch (Throwable $e) {
            self::marcar('ERROR', 'No se pudo sincronizar: '.mb_substr($e->getMessage(), 0, 300));
        } finally {
            $candado->release();
        }
    }

    public function failed(?Throwable $e): void
    {
        self::marcar('ERROR', 'La sincronización se detuvo: '.mb_substr($e?->getMessage() ?? 'tiempo agotado', 0, 300));
    }

    private static function marcar(string $estado, string $mensaje): void
    {
        Cache::put(self::LLAVE, ['estado' => $estado, 'mensaje' => $mensaje, 'desde' => now()->toIso8601String()], now()->addDay());
    }
}
