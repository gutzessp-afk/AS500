<?php

namespace App\Jobs;

use App\Matriz\FlujoMatriz;
use App\Models\Despiece;
use App\Support\Journal;
use App\Support\Tablero;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Generar con IA" para planos que YA tienen despiece: Groq propone los procesos de las piezas
 * que las reglas (§A.4b) no resolvieron. En el proceso de fondo para que el modal no se trabe.
 */
class ProponerProcesosIa implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /** @param  int[]  $despieceIds */
    public function __construct(public array $despieceIds) {}

    public function handle(): void
    {
        Journal::firmar('ia-groq');
        foreach (Despiece::whereIn('id', $this->despieceIds)->get() as $d) {
            FlujoMatriz::proponerConIa($d);
        }
        Tablero::olvidar();
    }
}
