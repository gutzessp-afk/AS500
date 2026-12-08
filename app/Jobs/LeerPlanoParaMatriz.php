<?php

namespace App\Jobs;

use App\Ia\Groq;
use App\Matriz\FlujoMatriz;
use App\Models\Despiece;
use App\Models\MatrizModelo;
use App\Planos\FlujoDespiece;
use App\Planos\LectorPlano;
use App\Support\Journal;
use App\Support\Tablero;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Generar con IA" de la Matriz corte: lee UN plano en el proceso de fondo y llena el despiece
 * que ya se creó en LEYENDO (así la matriz lo ve como "Leyendo…" desde el primer momento).
 *
 *   1. Copia el aprobado de otra revisión del mismo plano, si hay.
 *   2. Si no, LectorSinIa (las tablas y el cuadro de datos del PDF).
 *   3. Solo si eso no trae nada: Groq.
 *   4. Propone los procesos de cada pieza (reglas §A.4b y Groq para las que no se resuelvan).
 *
 * Todo queda EN REVISIÓN (BORRADOR): una persona lo aprueba. La matriz en borrador se completa sola.
 */
class LeerPlanoParaMatriz implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public int $despieceId) {}

    public function handle(): void
    {
        Journal::firmar('despiece-matriz');
        $d = Despiece::with('plano')->find($this->despieceId);
        if (! $d || $d->estado !== 'LEYENDO') {
            return;
        }
        $plano = $d->plano;
        $listo = null;

        try {
            $d->update(['progreso' => 'Leyendo las tablas del plano (sin IA)…']);
            if ($copia = FlujoDespiece::copiarDeOtraRevision($plano)) {
                // La matriz apuntaba a la versión en LEYENDO: ahora a la copia, y la vacía se borra
                DB::transaction(function () use ($d, $copia) {
                    MatrizModelo::where('despiece_id', $d->id)->update(['despiece_id' => $copia->id]);
                    $d->delete();
                });
                $listo = $copia;
            } elseif (FlujoDespiece::leerSinIa($plano, $d)) {
                $listo = $d->fresh();
            } elseif (config('sula.groq.api_key')) {
                Journal::firmar('ia-groq');
                $d->update(['origen' => 'IA', 'progreso' => 'El plano no trae tablas legibles: leyendo con IA…']);
                LectorPlano::leer($d);
                $listo = $d->fresh();
            } else {
                $d->update(['estado' => 'ERROR', 'progreso' => null,
                    'error' => 'El plano no trae tablas legibles y falta GROQ_API_KEY para leerlo con IA. Captúralo a mano.']);
            }
        } catch (Throwable $e) {
            $mensaje = mb_substr($e->getMessage(), 0, 900);
            if (Groq::esLimiteDiario($mensaje)) {
                $mensaje = 'Se acabó el cupo diario de Groq. Vuelve a leerlo mañana (botón "Leer despiece").';
            }
            Despiece::whereKey($d->id)->where('estado', 'LEYENDO')->update(['estado' => 'ERROR', 'progreso' => null, 'error' => $mensaje]);
            report($e);
        }

        if ($listo) {
            FlujoMatriz::proponerSiNoTiene($listo);
            FlujoMatriz::proponerConIa($listo);
        }
        Tablero::olvidar();
    }

    public function failed(?Throwable $e): void
    {
        Despiece::whereKey($this->despieceId)->where('estado', 'LEYENDO')->update([
            'estado' => 'ERROR', 'progreso' => null,
            'error' => 'La lectura se detuvo: '.mb_substr($e?->getMessage() ?? 'tiempo agotado', 0, 900),
        ]);
        Tablero::olvidar();
    }
}
