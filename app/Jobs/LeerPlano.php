<?php

namespace App\Jobs;

use App\Models\Despiece;
use App\Planos\LectorPlano;
use App\Support\Journal;
use App\Support\Tablero;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Trabajo en segundo plano: leer un plano con la IA.
 * Lo ejecuta "php artisan queue:work" (otra terminal), así la pantalla
 * no se congela mientras Groq trabaja; la pantalla solo va preguntando el avance.
 */
class LeerPlano implements ShouldQueue
{
    use Queueable;

    /**
     * Máximo 30 minutos (planos grandes + esperas por el límite de Groq).
     * OJO: DB_QUEUE_RETRY_AFTER en el .env debe ser MAYOR (2000), si no Laravel cree
     * que el trabajo murió y lo marca como fallido mientras todavía corre.
     */
    public int $timeout = 1800;

    /** Un solo intento: si falla, el usuario decide si lo vuelve a leer. */
    public int $tries = 1;

    public function __construct(public int $despieceId) {}

    public function handle(): void
    {
        // En la cola no pasa el middleware: firmamos el journal a mano
        Journal::firmar('ia-groq');

        $despiece = Despiece::with('plano')->find($this->despieceId);
        if (! $despiece || $despiece->estado !== 'LEYENDO') {
            return;
        }

        try {
            LectorPlano::leer($despiece);
        } catch (Throwable $e) {
            $despiece->update(['estado' => 'ERROR', 'progreso' => null, 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            report($e); // queda también en storage/logs/laravel.log
        }
    }

    /** Laravel lo llama si el trabajo muere (por ejemplo, se pasó del tiempo). */
    public function failed(?Throwable $e): void
    {
        Despiece::where('id', $this->despieceId)->where('estado', 'LEYENDO')->update([
            'estado' => 'ERROR',
            'progreso' => null,
            'error' => 'La lectura se detuvo: '.mb_substr($e?->getMessage() ?? 'tiempo agotado', 0, 900),
        ]);
        Tablero::olvidar();
    }
}
