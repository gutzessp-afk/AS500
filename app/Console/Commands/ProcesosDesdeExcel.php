<?php

namespace App\Console\Commands;

use App\Matriz\LectorXlsx;
use App\Matriz\LibroXlsx;
use App\Models\DespiecePiezaProceso;
use App\Models\Plano;
use App\Models\Proceso;
use App\Planos\LectorSinIa;
use App\Support\Journal;
use App\Support\Tablero;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Arranque con el Excel actual (spec §A.8c), UNA sola vez: pasa las "X" del Excel de matriz de corte
 * a las piezas de los despieces APROBADOS (despiece_pieza_procesos). Solo agrega X: no quita, no crea despieces, no cambia medidas.
 * El Excel es confidencial: va en datos-privados/ y no se sube al repo.
 */
class ProcesosDesdeExcel extends Command
{
    protected $signature = 'as500:procesos-desde-excel {archivo : Excel .xlsx con el formato de la matriz de corte} {--probar : Solo reporta, no guarda nada}';

    protected $description = 'Marca los procesos (X) de las piezas de los despieces aprobados leyendo el Excel de matriz de corte';

    private const NOMBRES = ['TUBO' => 'TUBO', 'LASER' => 'LASER', 'LAMINA' => 'LAMINA', 'TROQUEL' => 'TROQUEL', 'DOBLEZ' => 'DOBLEZ', 'ALAMBRON' => 'ALAMBRON'];

    public function handle(): int
    {
        $archivo = $this->argument('archivo');
        if (! is_file($archivo)) {
            $this->error("No existe {$archivo}.");

            return self::FAILURE;
        }
        $filas = LectorXlsx::filas($archivo);
        $llave = fn ($s) => trim(preg_replace('/\s+/', ' ', Str::ascii(LectorSinIa::llave((string) $s))));

        // 1) Encabezado: el renglón con CLAVE y los procesos
        $enc = null;
        foreach ($filas as $r => $celdas) {
            $textos = array_map($llave, $celdas);
            if (in_array('CLAVE', $textos, true) && array_intersect($textos, array_keys(self::NOMBRES))) {
                $enc = $r;
                break;
            }
        }
        if (! $enc) {
            $this->error('No encontré el renglón de encabezados (CLAVE … TUBO, LASER, LAMINA…).');

            return self::FAILURE;
        }
        $cab = array_map($llave, $filas[$enc]);
        $colClave = array_search('CLAVE', $cab, true);
        $descripciones = array_keys(array_filter($cab, fn ($t) => $t === 'DESCRIPCION'));
        $colSub = $descripciones[0] ?? null;
        $colPieza = $descripciones[1] ?? null;
        if (! $colClave || ! $colPieza) {
            $this->error('El encabezado necesita CLAVE y dos columnas DESCRIPCIÓN (modelo/subensamble y pieza).');

            return self::FAILURE;
        }
        $datos = array_filter($filas, fn ($k) => $k > $enc, ARRAY_FILTER_USE_KEY);

        // 2) La columna de la X de cada proceso: la misma o la vecina, con UN solo desplazamiento para todos
        //    (el que junta más "X"); así un proceso sin ninguna X no se queda con la columna del vecino
        $procesos = array_filter($cab, fn ($t) => isset(self::NOMBRES[$t]));
        $mejor = 0;
        $maximo = -1;
        foreach ([-1, 0, 1] as $d) {
            $n = 0;
            foreach (array_keys($procesos) as $c) {
                $n += count(array_filter($datos, fn ($f) => $llave($f[$c + $d] ?? '') === 'X'));
            }
            if ($n > $maximo) {
                [$mejor, $maximo] = [$d, $n];
            }
        }
        $colX = [];
        foreach ($procesos as $c => $t) {
            $colX[self::NOMBRES[$t]] = $c + $mejor;
        }
        $ids = Proceso::pluck('id', 'clave');
        $this->line('Procesos: '.collect($colX)->map(fn ($c, $p) => "{$p}: col ".($c ? LibroXlsx::columna($c) : '—'))->implode(' · '));

        // 3) Recorre modelos → subensambles → piezas
        $encontradas = 0;
        $noEncontradas = [];
        $sinAprobado = [];
        $nuevas = [];
        $claves = [];
        $sub = null;
        $despieces = [];
        foreach ($datos as $r => $f) {
            $clave = trim((string) ($f[$colClave] ?? ''));
            if (preg_match('/^(\d-\d-\d{4})-(\d{4})(?:\s*\/\s*(\d{2,4}))?/', $clave, $m)) {
                // Clave doble 2-1-0071-0007/08 → 0007 y 0008
                $claves = [$m[1].'-'.$m[2]];
                if (! empty($m[3])) {
                    $claves[] = $m[1].'-'.str_pad(substr($m[2], 0, 4 - strlen($m[3])).$m[3], 4, '0', STR_PAD_LEFT);
                }
                $sub = null;

                continue;
            }
            $pieza = $f[$colPieza] ?? null;
            if (! $pieza) {
                if ($colSub && ! empty($f[$colSub])) {
                    $sub = $llave($f[$colSub]);   // renglón de subensamble
                }

                continue;
            }
            if (! $claves || preg_match('/TIEMPO DE FABRICACION/', $llave(implode(' ', $f)))) {
                continue;
            }
            $marcadas = array_keys(array_filter($colX, fn ($c) => $c && $llave($f[$c] ?? '') === 'X'));
            if (! $marcadas) {
                continue;
            }
            foreach ($claves as $cl) {
                $despieces[$cl] ??= $this->despiece($cl);
                if (! $despieces[$cl]) {
                    $sinAprobado[$cl] = true;

                    continue;
                }
                $candidatas = $despieces[$cl]->filter(fn ($p) => $p['desc'] === $llave($pieza));
                $conSub = $sub ? $candidatas->filter(fn ($p) => $p['sub'] === $sub || str_contains($sub, $p['sub']) || str_contains($p['sub'], $sub)) : collect();
                $elegidas = $conSub->isNotEmpty() ? $conSub : $candidatas;
                if ($elegidas->isEmpty()) {
                    $noEncontradas[] = "{$cl} · {$pieza} (renglón {$r})";

                    continue;
                }
                $encontradas++;
                foreach ($elegidas as $p) {
                    foreach ($marcadas as $proc) {
                        if (isset($ids[$proc])) {
                            $nuevas[$p['id'].'-'.$ids[$proc]] = ['pieza_id' => $p['id'], 'proceso_id' => $ids[$proc]];
                        }
                    }
                }
            }
        }

        $this->info("Piezas encontradas: {$encontradas} · X a guardar: ".count($nuevas));
        if ($noEncontradas) {
            $this->warn('Piezas no encontradas ('.count($noEncontradas).'):');
            foreach ($noEncontradas as $t) {
                $this->line('  - '.$t);
            }
        }
        if ($sinAprobado) {
            $this->warn('Planos sin despiece aprobado: '.implode(', ', array_keys($sinAprobado)));
        }
        if ($this->option('probar')) {
            $this->comment('--probar: no se guardó nada.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($nuevas) {
            Journal::firmar(config('sula.usuario'));
            foreach (array_chunk(array_values($nuevas), 500) as $lote) {
                DespiecePiezaProceso::query()->insertOrIgnore($lote);
                Tablero::olvidar();
            }
        });
        $this->info('Listo: X guardadas en los despieces aprobados.');

        return self::SUCCESS;
    }

    /** Piezas del despiece aprobado de la clave (la revisión más reciente con aprobado). */
    private function despiece(string $clave)
    {
        $plano = Plano::where('clave', $clave)->where('activo', true)->whereHas('aprobado')->orderByDesc('revision')->with('aprobado.subensambles.piezas')->first();
        if (! $plano) {
            return null;
        }
        $llave = fn ($s) => trim(preg_replace('/\s+/', ' ', Str::ascii(LectorSinIa::llave((string) $s))));

        return $plano->aprobado->subensambles->flatMap(fn ($s) => $s->piezas->map(fn ($p) => ['id' => $p->id, 'sub' => $llave($s->nombre), 'desc' => $llave($p->descripcion)]));
    }
}
