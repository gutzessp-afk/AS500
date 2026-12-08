<?php

namespace App\Matriz;

use App\Models\Matriz;
use App\Models\Plano;
use App\Planos\AlmacenPdf;
use App\Support\Tablero;
use Illuminate\Support\Facades\DB;

/**
 * Lo que se hace con una matriz de ingeniería (v0.7 §3.5):
 *   subir (PDF/Excel de la compu o de Drive) → revisar (casillas de áreas) → aprobar → crear nueva versión.
 * Solo una versión aprobada por clave: al aprobar otra, la anterior pasa a REEMPLAZADA.
 */
final class FlujoMatrices
{
    public const AREAS_EDITABLES = ['TUBO', 'LASER', 'LAMINA', 'TROQUEL', 'DOBLEZ', 'ALAMBRON', 'SOLDAR'];

    /** Lee el archivo y crea la matriz "Por revisar". */
    public static function subir(string $ruta, string $nombreArchivo, ?int $planoId = null): Matriz
    {
        if (! Tablero::hay('matrices_ingenieria')) {
            throw new ErrorMatriz('Falta crear la tabla de matrices en esta base (migración 2026_12_07_100012). Pídele a Gutz correr php artisan migrate.');
        }
        $r = LectorMatrizIngenieria::leerArchivo($ruta, $nombreArchivo);
        if (! LectorMatrizIngenieria::totalPiezas($r)) {
            throw new ErrorMatriz("No se encontraron piezas en «{$nombreArchivo}». Revisa que sea la matriz de corte de ingeniería (tabla con DESCRIPCIÓN, MATERIAL y CANT.).");
        }
        $clave = $r['clave'] ?: pathinfo($nombreArchivo, PATHINFO_FILENAME);

        return DB::transaction(function () use ($r, $clave, $nombreArchivo, $planoId) {
            $version = (int) Matriz::where('clave', $clave)->lockForUpdate()->pluck('version')->max() + 1;

            return Matriz::create([
                'clave' => $clave,
                'modelo' => $r['modelo'] ?: '',
                'cliente' => $r['cliente'],
                'revision' => $r['revision'],
                'acabado' => $r['acabado'],
                'dimensiones' => $r['dimensiones'],
                'version' => $version,
                'estado' => 'BORRADOR',
                'datos' => ['total_producir' => $r['total_producir'], 'subensambles' => $r['subensambles']],
                'avisos' => array_values(array_unique($r['avisos'])),
                'archivo' => $nombreArchivo,
                'metodo' => $r['metodo'] ?? 'LECTOR',
                'plano_id' => $planoId,
                'subida_por' => config('sula.usuario'),
            ]);
        });
    }

    /** Subir desde Drive: el PDF de un plano del catálogo (se baja una copia local si hace falta). */
    public static function subirDeDrive(Plano $plano): Matriz
    {
        return self::subir(AlmacenPdf::ruta($plano), $plano->nombre, $plano->id);
    }

    /** Prender o apagar un área de una pieza (solo "Por revisar"). */
    public static function cambiarArea(Matriz $m, int $sub, int $pieza, string $area, bool $si): void
    {
        self::exigirEditable($m);
        if (! in_array($area, self::AREAS_EDITABLES, true)) {
            throw new ErrorMatriz('Esa área no existe.');
        }
        $datos = $m->datos;
        if (! isset($datos['subensambles'][$sub]['piezas'][$pieza])) {
            throw new ErrorMatriz('Esa pieza ya no existe: recarga la página.');
        }
        $procesos = $datos['subensambles'][$sub]['piezas'][$pieza]['procesos'] ?? [];
        $procesos = $si ? array_values(array_unique([...$procesos, $area])) : array_values(array_diff($procesos, [$area]));
        $datos['subensambles'][$sub]['piezas'][$pieza]['procesos'] = array_values(array_intersect(CalculoMatriz::ORDEN, $procesos));
        $m->datos = $datos;
        $m->estado = 'EN_REVISION';
        $m->save();
        $m->olvidarCalculo();
    }

    /** Cambiar clave, nombre o cliente (por si el lector no los encontró). */
    public static function cambiarEncabezado(Matriz $m, array $campos): void
    {
        self::exigirEditable($m);
        $m->fill(array_intersect_key(array_map(fn ($v) => trim((string) $v), $campos), array_flip(['clave', 'modelo', 'cliente'])));
        if ($m->clave === '') {
            throw new ErrorMatriz('La clave no puede quedar vacía.');
        }
        if ($m->isDirty('clave') && Matriz::where('clave', $m->clave)->where('version', $m->version)->whereKeyNot($m->id)->exists()) {
            $m->version = (int) Matriz::where('clave', $m->clave)->max('version') + 1;
        }
        $m->save();
    }

    public static function aprobar(Matriz $m): void
    {
        self::exigirEditable($m);
        if (! preg_match('/\d/', $m->clave)) {
            throw new ErrorMatriz('Escribe la clave del modelo antes de aprobar.');
        }
        $sinCantidad = [];
        foreach ($m->datos['subensambles'] ?? [] as $s) {
            foreach ($s['piezas'] as $p) {
                if (! is_numeric($p['cantidad'] ?? null) || $p['cantidad'] <= 0) {
                    $sinCantidad[] = $p['descripcion'] ?: '#'.$p['n'];
                }
            }
        }
        if ($sinCantidad) {
            throw new ErrorMatriz('No se puede aprobar: hay piezas sin cantidad ('.implode(', ', array_slice($sinCantidad, 0, 5)).'). Corrige la matriz y vuelve a subirla.');
        }
        DB::transaction(function () use ($m) {
            Matriz::where('clave', $m->clave)->where('estado', 'APROBADA')->whereKeyNot($m->id)->lockForUpdate()
                ->update(['estado' => 'REEMPLAZADA', 'actualizado_en' => now()]);
            $m->forceFill(['estado' => 'APROBADA', 'aprobada_en' => now(), 'aprobada_por' => config('sula.usuario')])->save();
        });
        Tablero::olvidar();
    }

    /** Copia de la aprobada para corregirla ("Crear nueva versión"). */
    public static function nuevaVersion(Matriz $m): Matriz
    {
        return DB::transaction(function () use ($m) {
            $version = (int) Matriz::where('clave', $m->clave)->lockForUpdate()->pluck('version')->max() + 1;
            $nueva = $m->replicate(['aprobada_en', 'aprobada_por', 'creado_en', 'actualizado_en']);
            $nueva->forceFill(['version' => $version, 'estado' => 'BORRADOR', 'subida_por' => config('sula.usuario'),
                'aprobada_en' => null, 'aprobada_por' => null])->save();

            return $nueva;
        });
    }

    /** La aprobada de una clave (la que usan los pedidos). */
    public static function aprobadaDe(string $clave): ?Matriz
    {
        return Matriz::where('clave', $clave)->where('estado', 'APROBADA')->first();
    }

    /** Lo que hay que revisar: los avisos del lector + Soldar sin área + piezas que no pasan por ningún área. */
    public static function avisos(Matriz $m): array
    {
        $avisos = $m->avisos ?? [];
        $c = $m->calculo();
        if (($c['por_area']['SOLDAR']['piezas'] ?? 0) > 0) {
            $avisos[] = 'Soldar: falta definir a qué área se suma ('.$c['por_area']['SOLDAR']['piezas'].' piezas). Se guarda, pero no suma horas.';
        }

        return array_values(array_unique($avisos));
    }

    private static function exigirEditable(Matriz $m): void
    {
        if (! $m->editable()) {
            throw new ErrorMatriz('Esta matriz ya está aprobada: para cambiarla, crea una nueva versión.');
        }
    }
}
