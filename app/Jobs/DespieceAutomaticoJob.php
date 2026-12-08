<?php

namespace App\Jobs;

use App\Ia\Groq;
use App\Planos\DespieceAutomatico;
use App\Planos\FlujoDespiece;
use App\Planos\LectorPlano;
use App\Support\Journal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Un paso del despiece automático: saca el despiece de UN plano y, si sigue prendido,
 * se manda a sí mismo otra vez para el siguiente.
 *
 *   1. Sin IA (copia de otra revisión aprobada, o tablas y cuadro del plano).
 *   2. Si no hubo nada y está permitido, con IA.
 *   3. Si tampoco, queda marcado "sin lectura" para que una persona decida.
 */
class DespieceAutomaticoJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function handle(): void
    {
        Journal::firmar('despiece-automatico');
        if (! DespieceAutomatico::activo()) {
            return;
        }

        // Una sola fila trabajando aunque alguien le dé "prender" varias veces
        $candado = Cache::lock('despiece-automatico', $this->timeout + 60);
        if (! $candado->get()) {
            return;
        }

        $siguienteEn = 1;   // segundos hasta el próximo plano
        $seguir = true;     // false = ya no hay planos o hubo una falla: la fila se detiene
        try {
            $plano = DespieceAutomatico::siguiente();
            if (! $plano) {
                DespieceAutomatico::avisar('Listo: todos los planos tienen despiece.');
                $seguir = false;

                return;
            }

            // ---------- 1. Sin IA ----------
            try {
                $listo = FlujoDespiece::sinIa($plano);
                $motivo = 'El plano no trae tablas de partes ni cuadro de datos legibles.';
            } catch (Throwable $e) {
                $listo = null;
                $motivo = 'No se pudo abrir el PDF: '.$e->getMessage();
                report($e);
            }
            if ($listo) {
                DespieceAutomatico::avisar(null);

                return;
            }

            // ---------- 2. Con IA (solo si está permitido) ----------
            if (! DespieceAutomatico::usaIa() || ! config('sula.groq.api_key')) {
                FlujoDespiece::marcarSinLectura($plano, $motivo.' Léelo con IA o captúralo a mano.');

                return;
            }

            Journal::firmar('ia-groq');
            $despiece = FlujoDespiece::leerConIa($plano, false, despachar: false);
            try {
                LectorPlano::leer($despiece);
                DespieceAutomatico::avisar(null);
            } catch (Throwable $e) {
                $mensaje = mb_substr($e->getMessage(), 0, 1000);
                if (Groq::esLimiteDiario($mensaje)) {
                    // Se acabó el cupo del día: el plano vuelve a la fila y se reintenta en una hora
                    $despiece->delete();
                    DespieceAutomatico::avisar('Se acabó el cupo diario de Groq. Se reanuda solo cuando haya cupo.');
                    $siguienteEn = 3600;
                } else {
                    $despiece->update(['estado' => 'ERROR', 'progreso' => null, 'error' => $mensaje]);
                }
                report($e);
            }
        } catch (Throwable $e) {
            // Falla inesperada: se pausa para no dar vueltas
            $seguir = false;
            DespieceAutomatico::pausar();
            DespieceAutomatico::avisar('Se pausó: '.mb_substr($e->getMessage(), 0, 500));
            report($e);

            return;
        } finally {
            $candado->release();
            if ($seguir && DespieceAutomatico::activo()) {
                self::dispatch()->onQueue(DespieceAutomatico::COLA)->delay(now()->addSeconds($siguienteEn));
            }
        }
    }
}
