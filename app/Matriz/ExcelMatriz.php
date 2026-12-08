<?php

namespace App\Matriz;

use App\Matriz\LibroXlsx as L;
use App\Models\MatrizCorte;

/**
 * "Descargar Excel" (spec §A.8b): mismo acomodo que el Excel que ya usa el taller.
 *   Hoja MATRIZ DE CORTE: encabezados en el renglón 2, panel congelado, un bloque por modelo
 *   (modelo → subensambles → piezas), por proceso una columna angosta para la X y otra con la cantidad
 *   (fórmula: si hay X, la cantidad total), y al final TIEMPO DE FABRICACIÓN con fórmulas SUM.
 *   Hoja RESUMEN: piezas y horas por área y el resumen de materiales.
 */
final class ExcelMatriz
{
    private const FIJAS = ['CLAVE', 'DESCRIPCIÓN', 'DESCRIPCIÓN', 'MATERIAL', 'CANT.', 'LARGO mm', 'ANCHO mm', 'NOTAS DE CORTE / BARRENOS', 'PÁG.', 'CANT. TOTAL'];

    public static function nombreArchivo(MatrizCorte $m): string
    {
        $nombre = trim(preg_replace('/[^\pL\pN \-]+/u', ' ', $m->nombre));

        return 'MATRIZ DE CORTE - PROCESOS '.preg_replace('/\s+/', ' ', $nombre).'.xlsx';
    }

    /** Escribe el libro en $ruta. */
    public static function guardar(MatrizCorte $m, string $ruta): void
    {
        $r = $m->resumen();
        $catalogo = $r['procesos'];
        $claves = array_keys($catalogo);
        $colX = fn (int $i) => 11 + $i * 2;          // K, M, O…
        $colCant = fn (int $i) => 12 + $i * 2;       // L, N, P…
        $ultima = 10 + count($claves) * 2;

        $filas = [];
        $filas[1] = [1 => ['v' => 'MATRIZ DE CORTE - PROCESOS '.$m->nombre, 's' => L::TITULO],
            8 => ['v' => ($m->folio ?? 'BORRADOR').' · proyecto '.$m->proyecto.($m->pedido ? ' · '.$m->pedido : ''), 's' => L::NEGRITA]];
        if (self::sinAprobar($m, $r)) {
            // "Marca de agua" del Excel: aviso en rojo arriba (los .xlsx no tienen marca de agua de verdad)
            $filas[1][4] = ['v' => 'BORRADOR · SIN APROBAR', 's' => L::ROJO];
        }
        foreach (self::FIJAS as $c => $t) {
            $filas[2][$c + 1] = ['v' => $t, 's' => L::CABECERA];
        }
        foreach ($claves as $i => $clave) {
            $filas[2][$colX($i)] = ['v' => 'X', 's' => L::CABECERA];
            $filas[2][$colCant($i)] = ['v' => mb_strtoupper($catalogo[$clave]['nombre']), 's' => L::CABECERA];
        }

        $f = 3;
        $primera = 3;
        foreach ($r['arbol'] as $mo) {
            $filas[$f] = [1 => ['v' => $mo['grupo'] ? substr($mo['clave'], 0, 8).'-'.$mo['grupo'] : $mo['clave'], 's' => L::MODELO],
                2 => ['v' => $mo['descripcion'], 's' => L::MODELO], 5 => ['v' => (int) $mo['cantidad'], 's' => L::MODELO],
                10 => ['v' => $mo['piezas_total'], 's' => L::MODELO]];
            for ($c = 3; $c <= $ultima; $c++) {
                $filas[$f][$c] ??= ['v' => null, 's' => L::MODELO];
            }
            $f++;
            foreach ($mo['subensambles'] as $s) {
                $filas[$f] = [1 => ['v' => $s['codigo'], 's' => L::SUBENSAMBLE], 2 => ['v' => $s['nombre'], 's' => L::SUBENSAMBLE],
                    5 => ['v' => $s['por_unidad'], 's' => L::SUBENSAMBLE], 9 => ['v' => $s['pagina'], 's' => L::SUBENSAMBLE], 10 => ['v' => $s['total'], 's' => L::SUBENSAMBLE]];
                for ($c = 3; $c <= $ultima; $c++) {
                    $filas[$f][$c] ??= ['v' => null, 's' => L::SUBENSAMBLE];
                }
                $f++;
                foreach ($s['piezas'] as $p) {
                    $fila = [1 => $p['codigo'], 3 => $p['descripcion'], 4 => $p['material_texto'] ?: $p['material'], 5 => $p['por_unidad'],
                        6 => (float) $p['largo_mm'] ?: null, 7 => (float) $p['ancho_mm'] ?: null,
                        8 => trim(($p['especificaciones'] ?: '').($p['notas'] && $p['notas'] !== $p['especificaciones'] ? ' · '.$p['notas'] : ''), ' ·'),
                        9 => $p['pagina'], 10 => ['v' => $p['total'], 's' => L::NEGRITA]];
                    foreach ($claves as $i => $clave) {
                        $x = L::columna($colX($i)).$f;
                        $fila[$colX($i)] = ['v' => isset($p['procesos'][$clave]) ? 'X' : null, 's' => L::X];
                        $fila[$colCant($i)] = ['f' => 'IF('.$x.'="X",J'.$f.',"")', 's' => L::NORMAL];
                    }
                    $filas[$f++] = $fila;
                }
            }
        }
        $ultimaPieza = $f - 1;

        // TIEMPO DE FABRICACIÓN
        $f += 1;
        $filas[$f] = [2 => ['v' => 'TIEMPO DE FABRICACIÓN', 's' => L::CABECERA], 3 => ['v' => 'PIEZAS', 's' => L::CABECERA],
            4 => ['v' => 'SEG. POR PIEZA', 's' => L::CABECERA], 5 => ['v' => 'SEGUNDOS', 's' => L::CABECERA], 6 => ['v' => 'HORAS', 's' => L::CABECERA]];
        $inicioTp = ++$f;
        foreach ($claves as $i => $clave) {
            $col = L::columna($colCant($i));
            $seg = $catalogo[$clave]['segundos'];
            $filas[$f] = [2 => ['v' => $catalogo[$clave]['nombre'], 's' => L::NEGRITA],
                3 => ['f' => "SUM({$col}{$primera}:{$col}{$ultimaPieza})", 's' => L::NUMERO],
                4 => $seg !== null ? ['v' => (float) $seg, 's' => L::NUMERO] : ['v' => 'sin tiempo medido', 's' => L::NORMAL],
                5 => $seg !== null ? ['f' => "C{$f}*D{$f}", 's' => L::NUMERO] : ['v' => null, 's' => L::NORMAL],
                6 => $seg !== null ? ['f' => "ROUND(E{$f}/3600,2)", 's' => L::NUMERO] : ['v' => null, 's' => L::NORMAL]];
            $f++;
        }
        $filas[$f] = [2 => ['v' => 'TOTAL', 's' => L::TOTAL], 3 => ['f' => 'SUM(C'.$inicioTp.':C'.($f - 1).')', 's' => L::TOTAL], 4 => ['v' => null, 's' => L::TOTAL],
            5 => ['f' => 'SUM(E'.$inicioTp.':E'.($f - 1).')', 's' => L::TOTAL], 6 => ['f' => 'ROUND(E'.$f.'/3600,2)', 's' => L::TOTAL]];

        $anchos = [1 => 14, 2 => 30, 3 => 32, 4 => 26, 5 => 7, 6 => 10, 7 => 10, 8 => 34, 9 => 6, 10 => 11];
        foreach ($claves as $i => $_) {
            $anchos[$colX($i)] = 3.5;
            $anchos[$colCant($i)] = 10;
        }

        $libro = (new L)->hoja('MATRIZ DE CORTE', $filas, $anchos, [], 'A3');
        $libro->hoja('RESUMEN', ...self::resumen($m, $r));
        $libro->guardar($ruta);
    }

    private static function resumen(MatrizCorte $m, array $r): array
    {
        $filas = [1 => [1 => ['v' => 'RESUMEN · '.$m->nombre, 's' => L::TITULO]],
            2 => [1 => ($m->folio ?? 'BORRADOR').' · '.$r['indicadores']['muebles'].' muebles · '.$r['indicadores']['piezas'].' piezas']];
        if (self::sinAprobar($m, $r)) {
            $filas[3] = [1 => ['v' => 'BORRADOR · SIN APROBAR: hay despieces sin aprobar, no sirve para producir.', 's' => L::ROJO]];
        }
        $filas[4] = [1 => ['v' => 'ÁREA', 's' => L::CABECERA], 2 => ['v' => 'PIEZAS', 's' => L::CABECERA], 3 => ['v' => 'SEGUNDOS', 's' => L::CABECERA], 4 => ['v' => 'HORAS', 's' => L::CABECERA]];
        $f = 5;
        foreach ($r['tiempos']['por_proceso'] as $t) {
            $filas[$f++] = [1 => ['v' => $t['nombre'], 's' => L::NEGRITA], 2 => $t['piezas'], 3 => $t['segundos'] ?? 'sin tiempo medido', 4 => $t['horas']];
        }
        $filas[$f] = [1 => ['v' => 'TOTAL', 's' => L::TOTAL], 2 => ['v' => null, 's' => L::TOTAL], 3 => ['f' => 'SUM(C5:C'.($f - 1).')', 's' => L::TOTAL], 4 => ['f' => 'ROUND(C'.$f.'/3600,2)', 's' => L::TOTAL]];
        $f += 2;
        $filas[$f++] = [1 => ['v' => 'MATERIAL', 's' => L::CABECERA], 2 => ['v' => 'CANTIDAD', 's' => L::CABECERA], 3 => ['v' => 'DETALLE', 's' => L::CABECERA], 4 => ['v' => 'PIEZAS', 's' => L::CABECERA]];
        foreach (ArmadorMatriz::CLASES as $clase => $titulo) {
            if (empty($r['resumen'][$clase])) {
                continue;
            }
            $filas[$f++] = [1 => ['v' => mb_strtoupper($titulo), 's' => L::ROJO]];
            foreach ($r['resumen'][$clase] as $x) {
                [$cant, $det] = match ($clase) {
                    'TUBO' => [$x['barras'].' barras', $x['neto_m'].' m netos'],
                    'LAMINA' => [$x['hojas'].' hojas', $x['m2_merma'].' m² con merma'.($x['kg'] ? ' · '.$x['kg'].' kg' : '')],
                    'TABLERO', 'PLASTICO' => [$x['m2_merma'].' m²', 'con merma'],
                    default => [$x['piezas'].' pzas', ''],
                };
                $filas[$f++] = [1 => $x['material'], 2 => $cant, 3 => $det, 4 => $x['piezas']];
            }
        }

        return [$filas, [1 => 44, 2 => 16, 3 => 30, 4 => 10]];
    }

    /** Borrador con algún modelo (con cantidad) cuyo despiece todavía no está aprobado. */
    private static function sinAprobar(MatrizCorte $m, array $r): bool
    {
        return $m->esBorrador() && ($r['indicadores']['sin_aprobar'] ?? 0) > 0;
    }
}
