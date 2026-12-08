<?php

namespace App\Matriz;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Tiempos de proceso (T.P.) de la matriz, como en el pizarrón:
 *   T.P. de una pieza en un proceso = total de piezas × segundos estándar de ese proceso.
 *   horas = segundos / 3600, redondeo HALF_UP a 2 decimales.
 * También PROPONE qué procesos lleva una pieza nueva (la persona los cambia con casillas).
 * Todo con BigDecimal (escala 2). NO toca la base de datos: se prueba sin Laravel.
 */
final class TiemposProceso
{
    /** Palabras que piden doblez. */
    private const DOBLEZ = '/DOBL|90\s*°|90\s*GRADOS|PESTA[ÑN]A|CEJA|BAGUETA|VAGUETA|CENEFA|M[EÉ]NSULA|REFUERZO|CUERPO|TAPA\s+LAT/u';

    /** Palabras que piden troquel (barrenos, ranuras). */
    private const TROQUEL = '/THRU|BARRENO|[ØΦ]\s*\d[^\n]*PASAD|PASADO|TROQUEL|RANURA|MUESCA|PERFORA/u';

    /**
     * Procesos que se le proponen a una pieza (claves del catálogo, en el orden del Excel).
     *
     * @param  array  $pieza  descripcion, notas, material_texto, largo_mm, ancho_mm
     * @param  array|null  $material  ['categoria' => 'METAL', 'tipo' => 'AREA_KG', 'descripcion' => '…', 'calibre' => 18]
     * @return string[] p. ej. ['LAMINA', 'TROQUEL', 'DOBLEZ']
     */
    public static function proponer(array $pieza, ?array $material): array
    {
        $matTexto = mb_strtoupper(trim(($pieza['material_texto'] ?? '').' '.($material['descripcion'] ?? '')));
        $texto = mb_strtoupper(($pieza['descripcion'] ?? '').' '.($pieza['notas'] ?? ''));
        $categoria = $material['categoria'] ?? null;
        $tipo = $material['tipo'] ?? null;
        $procesos = [];

        $esAlambron = str_contains($matTexto, 'ALAMBR');
        $esTubo = ! $esAlambron && (preg_match('/^T-|\bTUBO|\bPERFIL|\bPTR\b|\bT-(REC|CUA|RED)/u', $matTexto)
            || ($categoria === 'METAL' && $tipo === 'LINEAL'));
        $esLamina = ! $esTubo && ! $esAlambron && (preg_match('/\bL[AÁ]M(INA)?\b|\bLAM\b|\bCAL(IBRE)?\.?\s*\d|\bC[.-]\s*\d{2}\b/u', $matTexto)
            || ($categoria === 'METAL' && in_array($tipo, ['AREA', 'AREA_KG'], true)));

        if ($esAlambron) {
            $procesos[] = 'ALAMBRON';
            if (preg_match(self::DOBLEZ, $texto)) {
                $procesos[] = 'DOBLEZ';
            }

            return $procesos;
        }
        if ($esTubo) {
            return ['TUBO'];
        }
        if ($esLamina) {
            $calibre = $material['calibre'] ?? self::calibre($matTexto);
            $largo = (float) ($pieza['largo_mm'] ?? 0);
            $ancho = (float) ($pieza['ancho_mm'] ?? 0);
            $chica = $largo > 0 && $ancho > 0 && $largo < 150 && $ancho < 150;
            if (($calibre !== null && $calibre >= 11 && $calibre <= 16) || $chica) {
                $procesos[] = 'LASER';
            } else {
                $procesos[] = 'LAMINA';
                if (preg_match(self::TROQUEL, $texto)) {
                    $procesos[] = 'TROQUEL';
                }
            }
            if (preg_match(self::DOBLEZ, $texto)) {
                $procesos[] = 'DOBLEZ';
            }
        }

        return $procesos;
    }

    /** "LAMINA CRS C.22" / "CAL. 18" / "C-14" → 22 / 18 / 14 */
    public static function calibre(string $texto): ?int
    {
        if (preg_match('/\b(?:CAL(?:IBRE)?|C)\s*[.\-]?\s*(\d{1,2})\b/u', mb_strtoupper($texto), $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * T.P. de una fila (una pieza con su total de piezas).
     *
     * @param  string  $totalPiezas  cuántas piezas se hacen en el pedido
     * @param  array<string, string|null>  $procesosDeLaPieza  clave → segundos propios de la pieza (null = los del catálogo)
     * @param  array<string, array{segundos: ?string}>  $catalogo  clave → ['segundos' => '40.2' | null, …]
     * @return array{por_proceso: array<string, ?string>, total_segundos: string}
     *                                                                            por_proceso: segundos de cada proceso marcado (null si el proceso no tiene tiempo medido)
     */
    public static function fila(string $totalPiezas, array $procesosDeLaPieza, array $catalogo): array
    {
        $total = BigDecimal::of($totalPiezas);
        $suma = BigDecimal::zero();
        $porProceso = [];
        foreach ($catalogo as $clave => $p) {
            if (! array_key_exists($clave, $procesosDeLaPieza)) {
                continue;
            }
            $seg = $procesosDeLaPieza[$clave] ?? ($p['segundos'] ?? null);
            if ($seg === null || $seg === '') {
                $porProceso[$clave] = null;   // cuenta piezas, no horas

                continue;
            }
            $s = $total->multipliedBy(BigDecimal::of($seg))->toScale(2, RoundingMode::HalfUp);
            $porProceso[$clave] = (string) $s;
            $suma = $suma->plus($s);
        }

        return ['por_proceso' => $porProceso, 'total_segundos' => (string) $suma->toScale(2, RoundingMode::HalfUp)];
    }

    /**
     * Suma de todas las filas → piezas, segundos y horas por proceso y el total.
     *
     * @param  array<array{piezas: string, por_proceso: array<string, ?string>}>  $filas
     * @param  array<string, array{nombre?: string, color?: string, segundos: ?string}>  $catalogo
     * @return array{por_proceso: array<string, array>, total_segundos: string, total_horas: string, turnos: string}
     */
    public static function totales(array $filas, array $catalogo = []): array
    {
        $claves = array_unique(array_merge(array_keys($catalogo), ...array_map(fn ($f) => array_keys($f['por_proceso']), $filas ?: [['por_proceso' => []]])));
        $piezas = array_fill_keys($claves, BigDecimal::zero());
        $segundos = array_fill_keys($claves, BigDecimal::zero());
        $conTiempo = array_fill_keys($claves, false);

        foreach ($filas as $f) {
            foreach ($f['por_proceso'] as $clave => $s) {
                $piezas[$clave] = $piezas[$clave]->plus(BigDecimal::of($f['piezas']));
                if ($s !== null) {
                    $segundos[$clave] = $segundos[$clave]->plus(BigDecimal::of($s));
                    $conTiempo[$clave] = true;
                }
            }
        }

        $total = BigDecimal::zero();
        $porProceso = [];
        foreach ($claves as $clave) {
            $medido = $conTiempo[$clave] || ($catalogo[$clave]['segundos'] ?? null) !== null;
            $total = $total->plus($segundos[$clave]);
            $porProceso[$clave] = [
                'nombre' => $catalogo[$clave]['nombre'] ?? $clave,
                'color' => $catalogo[$clave]['color'] ?? '#a1a1aa',
                'segundos_pieza' => $catalogo[$clave]['segundos'] ?? null,
                'piezas' => self::limpio($piezas[$clave]),
                'segundos' => $medido ? (string) $segundos[$clave]->toScale(2, RoundingMode::HalfUp) : null,
                'horas' => $medido ? self::horas($segundos[$clave]) : null,
            ];
        }

        return [
            'por_proceso' => $porProceso,
            'total_segundos' => (string) $total->toScale(2, RoundingMode::HalfUp),
            'total_horas' => self::horas($total),
            'turnos' => (string) $total->dividedBy(3600 * 8, 2, RoundingMode::HalfUp),
        ];
    }

    /** segundos → horas con 2 decimales (HALF_UP). */
    public static function horas(BigDecimal|string $segundos): string
    {
        return (string) BigDecimal::of((string) $segundos)->dividedBy(3600, 2, RoundingMode::HalfUp);
    }

    /** 560.0000 → "560" · 2.5000 → "2.5" */
    private static function limpio(BigDecimal $n): string
    {
        $s = (string) $n->strippedOfTrailingZeros();

        return str_contains($s, 'E') ? (string) $n->toScale(4) : $s;
    }
}
