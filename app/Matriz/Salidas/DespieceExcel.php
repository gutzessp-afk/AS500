<?php

namespace App\Matriz\Salidas;

use App\Matriz\CalculoMatriz;
use App\Matriz\LibroXlsx;
use App\Matriz\LibroXlsx as L;
use App\Support\Fechas;
use Carbon\CarbonImmutable;

/**
 * Hoja "DESP COMPLETO" (ingeniería). v0.7.1: ya no calcula nada, pinta lo que trae DatosDespiece.
 * Lleva fórmulas como el ejemplo (CANT. TOTAL, minutos por pieza, SUMIF por área, total y turnos) para que se
 * recalcule si alguien edita, y junto a cada fórmula su resultado ya calculado (el mismo número que el PDF).
 * El material se escribe tal cual viene en la matriz: si viene vacío, queda vacío (nunca "COMPRA").
 * Se escribe con LibroXlsx (PhpSpreadsheet pide la extensión gd, que este servidor no tiene).
 */
final class DespieceExcel
{
    /** Columnas fijas antes de la ruta. */
    private const FIJAS = ['CLAVE', 'DESCRIPCIÓN', 'MATERIAL', 'CANT.', 'LARGO mm', 'ANCHO mm', 'NOTAS DE CORTE / BARRENOS', 'PÁG.', 'CANT. TOTAL'];

    public static function guardar(array $d, string $ruta): void
    {
        (new LibroXlsx)->hoja('DESP COMPLETO', ...self::hoja($d))->guardar($ruta);
    }

    /** @return array{0: array, 1: array, 2: array, 3: string} filas, anchos, combinadas, congelar */
    public static function hoja(array $d): array
    {
        $areas = $d['areas'];
        $claves = $d['columnas'];
        $nFijas = count(self::FIJAS);
        $colArea = fn (int $i) => $nFijas + 1 + $i;               // columna de la X de cada área
        $colMin = $nFijas + count($claves) + 1;                   // MINUTOS
        $C = fn (int $c) => LibroXlsx::columna($c);

        $f = [];
        $f[1] = [1 => ['v' => 'DESPIECE COMPLETO · '.trim($d['clave'].' '.$d['modelo']), 's' => L::TITULO]];
        $f[2] = [1 => ['v' => 'Cliente: '.($d['cliente'] ?: '—'), 's' => L::NEGRITA],
            3 => ['v' => $d['tipo'] === 'matriz' ? 'Versión '.$d['version'].' · '.self::muebles($d['muebles']) : 'Pedido: '.($d['pedido'] ?: '—'), 's' => L::NEGRITA],
            5 => ['v' => 'Orden: '.($d['orden'] ?: '—'), 's' => L::NEGRITA],
            7 => ['v' => 'Entrega: '.Fechas::corta($d['entrega'] ? CarbonImmutable::parse($d['entrega']) : null), 's' => L::NEGRITA]];
        if ($d['por_revisar']) {
            $f[2][$colArea(0)] = ['v' => 'POR REVISAR · no liberar a planta', 's' => L::ROJO];
        }
        $cab = 4;
        foreach (self::FIJAS as $i => $t) {
            $f[$cab][$i + 1] = ['v' => $t, 's' => L::CABECERA];
        }
        foreach ($claves as $i => $c) {
            $f[$cab][$colArea($i)] = ['v' => mb_strtoupper($areas[$c]['nombre']).($areas[$c]['suma'] ? '' : ' *'), 's' => L::CABECERA];
        }
        $f[$cab][$colMin] = ['v' => 'MINUTOS', 's' => L::CABECERA];
        $f[$cab - 1] = [$colArea(0) => ['v' => 'RUTA (X = pasa por el área)', 's' => L::GRIS]];
        $combinadas = ['A1:'.$C($colMin).'1', $C($colArea(0)).'3:'.$C($colArea(count($claves) - 1)).'3'];

        $r = $cab + 1;
        $primera = $r;
        foreach ($d['modelos'] as $m) {
            $f[$r] = [1 => ['v' => $m['clave'], 's' => L::MODELO], 2 => ['v' => $m['modelo'], 's' => L::MODELO],
                3 => ['v' => self::muebles($m['cantidad']), 's' => L::MODELO], 4 => ['v' => $m['cantidad'], 's' => L::MODELO],
                9 => ['v' => $m['piezas'], 's' => L::MODELO]];
            $r++;
            foreach ($m['grupos'] as $g) {
                $f[$r] = [1 => ['v' => $g['codigo'], 's' => L::SUBENSAMBLE], 2 => ['v' => $g['nombre'], 's' => L::SUBENSAMBLE],
                    3 => ['v' => "×{$g['por_mueble']} por mueble", 's' => L::SUBENSAMBLE], 8 => ['v' => $g['pagina'] ?? '', 's' => L::SUBENSAMBLE]];
                $r++;
                foreach ($g['filas'] as $p) {
                    $fila = [
                        1 => $p['codigo'],
                        2 => $p['descripcion'],
                        3 => $p['material'],
                        4 => $p['cantidad'] ?? '',
                        5 => self::medida($p['largo']),
                        6 => self::medida($p['ancho']),
                        7 => $p['sin_area'] ? ['v' => trim(($p['notas'] ? $p['notas'].' · ' : '').'No pasa por áreas'), 's' => L::GRIS] : $p['notas'],
                        8 => $p['pagina'] ?? '',
                        9 => ['f' => "D{$r}*{$p['por_mueble']}*{$m['cantidad']}", 'v' => $p['total'], 's' => L::NUMERO],
                    ];
                    $minutos = [];
                    foreach ($claves as $i => $c) {
                        $col = $colArea($i);
                        $fila[$col] = ['v' => $p['areas'][$c] !== null ? 'X' : '', 's' => L::X];
                        if ($areas[$c]['suma']) {
                            $minutos[] = 'IF('.$C($col).$r.'="X",I'.$r.'*'.$areas[$c]['minutos_pieza'].',0)';
                        }
                    }
                    $fila[$colMin] = ['f' => 'ROUND('.implode('+', $minutos).',2)', 'v' => $p['minutos'], 's' => L::NUMERO];
                    $f[$r] = $fila;
                    $r++;
                }
            }
        }
        $fin = max($primera, $r - 1);

        // TIEMPO DE FABRICACIÓN (con fórmulas y su resultado)
        $r += 1;
        $f[$r] = [2 => ['v' => 'TIEMPO DE FABRICACIÓN', 's' => L::CABECERA], 3 => ['v' => 'PIEZAS', 's' => L::CABECERA],
            4 => ['v' => 'MIN. POR PIEZA', 's' => L::CABECERA], 5 => ['v' => 'MINUTOS', 's' => L::CABECERA], 6 => ['v' => 'HORAS', 's' => L::CABECERA]];
        $r++;
        $sumables = [];
        foreach ($claves as $i => $c) {
            $col = $C($colArea($i));
            $a = $d['por_area'][$c];
            $f[$r] = [
                2 => ['v' => $a['nombre'].($a['suma'] ? '' : ' (no suma: falta definir el área)'), 's' => $a['suma'] ? L::NEGRITA : L::GRIS],
                3 => ['f' => "SUMIF({$col}{$primera}:{$col}{$fin},\"X\",I{$primera}:I{$fin})", 'v' => $a['piezas'], 's' => L::NUMERO],
                4 => ['v' => $a['minutos_pieza'], 's' => L::NUMERO],
                5 => ['f' => "ROUND(C{$r}*D{$r},2)", 'v' => $a['minutos'], 's' => L::NUMERO],
                6 => ['f' => "ROUND(E{$r}/60,2)", 'v' => $a['horas'], 's' => L::NUMERO],
            ];
            if ($a['suma']) {
                $sumables[] = $r;
            }
            $r++;
        }
        $suma = fn (string $col) => $sumables ? implode('+', array_map(fn ($x) => $col.$x, $sumables)) : '0';
        $piezasSuman = array_sum(array_map(fn ($a) => $a['suma'] ? $a['piezas'] : 0, $d['por_area']));
        $f[$r] = [2 => ['v' => 'TOTAL', 's' => L::TOTAL], 3 => ['f' => $suma('C'), 'v' => $piezasSuman, 's' => L::TOTAL],
            5 => ['f' => $suma('E'), 'v' => $d['minutos'], 's' => L::TOTAL], 6 => ['f' => "ROUND(E{$r}/60,2)", 'v' => $d['horas'], 's' => L::TOTAL]];
        $total = $r;
        $r++;
        $porTurno = $d['horas_por_turno'];
        $f[$r] = [2 => ['v' => 'TURNOS (de '.CalculoMatriz::horas($porTurno).')', 's' => L::NEGRITA],
            6 => ['f' => "ROUND(F{$total}/{$porTurno},2)", 'v' => $d['turnos'], 's' => L::NUMERO]];
        $r += 2;
        $f[$r] = [2 => ['v' => 'Total de piezas: '.$d['piezas'].' · '.CalculoMatriz::horas($d['horas']).' · '.$d['turnos'].' turnos. '
            .'Material tal cual viene en la matriz de ingeniería.', 's' => L::NORMAL]];
        foreach ($d['avisos'] as $aviso) {
            $f[++$r] = [2 => ['v' => '• '.$aviso, 's' => L::GRIS]];
        }

        $anchos = [1 => 15, 2 => 38, 3 => 30, 4 => 7, 5 => 10, 6 => 10, 7 => 42, 8 => 6, 9 => 9];
        foreach ($claves as $i => $c) {
            $anchos[$colArea($i)] = 9;
        }
        $anchos[$colMin] = 10;

        return [$f, $anchos, $combinadas, 'A'.($cab + 1)];
    }

    public static function muebles(int $n): string
    {
        return $n === 1 ? '1 mueble' : $n.' muebles';
    }

    /** 1,158.2 → 1158.2 (número); 3/4"x3/4" se queda como texto. */
    public static function medida(mixed $v): int|float|string
    {
        $t = str_replace(',', '', trim((string) $v));

        return is_numeric($t) ? $t + 0 : trim((string) $v);
    }

    /** Se queda por compatibilidad (DatosDespiece::corto es el bueno). */
    public static function corto(string $clave): string
    {
        return DatosDespiece::corto($clave);
    }

    public static function limpio(string $s): string
    {
        return trim(preg_replace('/[^\pL\pN ._\-·]+/u', '-', $s), ' -');
    }
}
