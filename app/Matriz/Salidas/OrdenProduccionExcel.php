<?php

namespace App\Matriz\Salidas;

use App\Matriz\CalculoMatriz;
use App\Matriz\LibroXlsx;
use App\Matriz\LibroXlsx as L;
use App\Support\Fechas;
use Carbon\CarbonImmutable;

/**
 * Orden de producción para planta. v0.7.1: pinta lo que trae DatosOrden (no calcula nada).
 *   "FORMATO DE OP PLANTA": cliente, pedido, Nº de orden, entrega; piezas por subensamble con ☐ donde pasan y —
 *      donde no; notas en blanco para el encargado de área; piezas y horas por área; instrucción y 4 firmas.
 *   "TIEMPO DE FABRICACIÓN": minutos por pieza de cada área y lo que suma esta orden.
 * El mismo contenido sale en PDF con OrdenProduccionPdf.
 */
final class OrdenProduccionExcel
{
    public static function guardar(array $d, string $ruta): void
    {
        (new LibroXlsx)
            ->hoja('FORMATO DE OP PLANTA', ...self::planta($d))
            ->hoja('TIEMPO DE FABRICACIÓN', ...self::tiempos($d))
            ->guardar($ruta);
    }

    private static function planta(array $d): array
    {
        $areas = $d['areas'];
        $claves = DatosOrden::columnasImpresas($d);
        // Modelo · Descripción · Material · Pág. · Largo · Ancho · Notas · Cant. total · áreas
        $cols = ['MODELO', 'DESCRIPCIÓN', 'MATERIAL', 'PÁG.', 'LARGO mm', 'ANCHO mm', 'NOTAS (por encargado de área)', 'CANT. TOTAL'];
        $col0 = count($cols) + 1;
        $ultima = $col0 + count($claves) - 1;
        $C = fn (int $c) => LibroXlsx::columna($c);
        $entrega = $d['entrega'] ? Fechas::corta(CarbonImmutable::parse($d['entrega'])) : '____________________';

        $f = [];
        $f[1] = [1 => ['v' => 'ORDEN DE PRODUCCIÓN', 's' => L::TITULO], $ultima => ['v' => $d['orden'] ?: 'SIN LIBERAR', 's' => L::ROJO]];
        $f[2] = [1 => ['v' => 'CLIENTE: '.($d['cliente'] ?: '—'), 's' => L::NEGRITA], 3 => ['v' => 'PEDIDO: '.($d['pedido'] ?: '—'), 's' => L::NEGRITA],
            5 => ['v' => 'Nº DE ORDEN: '.($d['orden'] ?: '—'), 's' => L::NEGRITA], 7 => ['v' => 'ENTREGA: '.$entrega, 's' => L::NEGRITA]];
        $f[3] = [1 => ['v' => DespieceExcel::muebles($d['muebles']).' · '.$d['piezas'].' piezas · '.CalculoMatriz::horas($d['horas']).' · '.$d['turnos'].' turnos', 's' => L::NORMAL]];
        if ($d['por_revisar']) {
            $f[3][7] = ['v' => 'POR REVISAR · no liberar a planta', 's' => L::ROJO];
        }
        $cab = 5;
        foreach ($cols as $i => $t) {
            $f[$cab][$i + 1] = ['v' => $t, 's' => L::CABECERA];
        }
        foreach ($claves as $i => $c) {
            $f[$cab][$col0 + $i] = ['v' => mb_strtoupper($areas[$c]['nombre']), 's' => L::CABECERA];
        }

        $r = $cab + 1;
        foreach ($d['modelos'] as $m) {
            $f[$r] = [1 => ['v' => $m['clave'], 's' => L::MODELO], 2 => ['v' => $m['modelo'], 's' => L::MODELO],
                3 => ['v' => DespieceExcel::muebles($m['cantidad']), 's' => L::MODELO]];
            $r++;
            foreach ($m['grupos'] as $g) {
                $f[$r] = [1 => ['v' => $g['codigo'], 's' => L::SUBENSAMBLE], 2 => ['v' => $g['nombre'].' · ×'.$g['por_mueble'].' por mueble', 's' => L::SUBENSAMBLE]];
                $r++;
                foreach ($g['filas'] as $p) {
                    $fila = [1 => $m['clave'], 2 => $p['descripcion'], 3 => $p['material'], 4 => $p['pagina'] ?? '',
                        5 => DespieceExcel::medida($p['largo']), 6 => DespieceExcel::medida($p['ancho']),
                        7 => $p['sin_area'] ? ['v' => 'No pasa por áreas', 's' => L::GRIS] : ['v' => '', 's' => L::NORMAL],
                        8 => ['v' => $p['total'], 's' => L::X]];
                    foreach ($claves as $i => $c) {
                        $fila[$col0 + $i] = ['v' => $p['pasa'][$c] ? '☐' : '—', 's' => L::X];
                    }
                    $f[$r] = $fila;
                    $r++;
                }
            }
        }

        // Piezas y horas por área
        $r++;
        $f[$r] = [2 => ['v' => 'ÁREA', 's' => L::CABECERA], 3 => ['v' => 'PIEZAS POR ÁREA', 's' => L::CABECERA], 4 => ['v' => 'HORAS ESTIMADAS', 's' => L::CABECERA]];
        $r++;
        foreach ($claves as $c) {
            $a = $d['por_area'][$c];
            $f[$r] = [2 => ['v' => $a['nombre'].($a['suma'] ? '' : ' (no suma)'), 's' => $a['suma'] ? L::NEGRITA : L::GRIS],
                3 => ['v' => $a['piezas'], 's' => L::NUMERO], 4 => ['v' => $a['suma'] ? $a['horas'] : '—', 's' => L::NUMERO]];
            $r++;
        }
        $f[$r] = [2 => ['v' => 'TOTAL', 's' => L::TOTAL], 3 => ['v' => $d['piezas'], 's' => L::TOTAL], 4 => ['v' => $d['horas'], 's' => L::TOTAL]];
        $r++;
        $f[$r] = [2 => ['v' => 'TURNOS (de '.CalculoMatriz::horas($d['horas_por_turno']).')', 's' => L::NEGRITA], 4 => ['v' => $d['turnos'], 's' => L::NUMERO]];
        $r += 2;
        $f[$r] = [2 => ['v' => 'Palomea el cuadro cuando el área termine la pieza.', 's' => L::NEGRITA]];
        $r += 3;
        // 4 firmas
        $firmas = [2 => 'Elaboró · Ingeniería', 3 => 'Autorizó · Planeación', 7 => 'Recibió · Encargado de área', $col0 => 'Fecha de terminado'];
        foreach ($firmas as $c => $t) {
            $f[$r][$c] = ['v' => '______________________', 's' => L::NORMAL];
            $f[$r + 1][$c] = ['v' => $t, 's' => L::NEGRITA];
        }

        $anchos = [1 => 15, 2 => 36, 3 => 28, 4 => 6, 5 => 10, 6 => 10, 7 => 34, 8 => 10];
        foreach ($claves as $i => $c) {
            $anchos[$col0 + $i] = 9;
        }

        return [$f, $anchos, ['A1:'.$C($ultima - 1).'1'], 'A'.($cab + 1)];
    }

    private static function tiempos(array $d): array
    {
        $f = [];
        $f[1] = [1 => ['v' => 'TIEMPO DE FABRICACIÓN', 's' => L::TITULO]];
        $f[2] = [1 => ['v' => 'Minutos por pieza de cada área (Ajustes → Procesos y tiempos). Soldar se guarda pero no suma horas hasta definir su área.', 's' => L::NORMAL]];
        $f[4] = [1 => ['v' => 'ÁREA', 's' => L::CABECERA], 2 => ['v' => 'MIN. POR PIEZA', 's' => L::CABECERA], 3 => ['v' => 'PIEZAS EN ESTA ORDEN', 's' => L::CABECERA],
            4 => ['v' => 'MINUTOS', 's' => L::CABECERA], 5 => ['v' => 'HORAS', 's' => L::CABECERA]];
        $r = 5;
        $sumables = [];
        foreach ($d['columnas'] as $c) {
            $a = $d['por_area'][$c];
            $f[$r] = [1 => ['v' => $a['nombre'], 's' => $a['suma'] ? L::NEGRITA : L::GRIS], 2 => ['v' => $a['minutos_pieza'], 's' => L::NUMERO],
                3 => ['v' => $a['piezas'], 's' => L::NUMERO], 4 => ['f' => "ROUND(B{$r}*C{$r},2)", 'v' => $a['minutos'], 's' => L::NUMERO],
                5 => ['f' => "ROUND(D{$r}/60,2)", 'v' => $a['horas'], 's' => L::NUMERO]];
            if ($a['suma']) {
                $sumables[] = $r;
            }
            $r++;
        }
        $f[$r] = [1 => ['v' => 'TOTAL', 's' => L::TOTAL], 4 => ['f' => $sumables ? implode('+', array_map(fn ($x) => "D{$x}", $sumables)) : '0', 'v' => $d['minutos'], 's' => L::TOTAL],
            5 => ['f' => "ROUND(D{$r}/60,2)", 'v' => $d['horas'], 's' => L::TOTAL]];

        return [$f, [1 => 26, 2 => 15, 3 => 20, 4 => 12, 5 => 10], [], null];
    }
}
