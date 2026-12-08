<?php

namespace App\Matriz;

use App\Models\Proceso;
use Throwable;

/**
 * Cuentas de una matriz de ingeniería (v0.7 §5), sin base de datos:
 *   piezas por mueble = cantidad × subensambles por mueble
 *   minutos de un área = piezas que pasan por ella × minutos por pieza del área
 *   horas = minutos / 60 · turnos = horas / horas_por_turno
 * Siempre en minutos y horas (nunca segundos). Las áreas con 'suma' => false (Soldar) se cuentan pero no suman horas.
 */
final class CalculoMatriz
{
    /** Orden en que se muestran las áreas. */
    public const ORDEN = ['TUBO', 'LASER', 'LAMINA', 'TROQUEL', 'DOBLEZ', 'ALAMBRON', 'SOLDAR'];

    /**
     * Las áreas con sus minutos por pieza: los de config/sula.php, o los de Ajustes → Procesos y tiempos si ya existen.
     *
     * @return array<string, array{nombre: string, minutos: float, suma: bool}>
     */
    public static function areas(): array
    {
        $areas = config('sula.areas');
        try {
            foreach (Proceso::catalogo(false) as $clave => $p) {
                if (isset($areas[$clave]) && $p['segundos'] !== null) {
                    $areas[$clave]['minutos'] = round((float) $p['segundos'] / 60, 4);
                    $areas[$clave]['nombre'] = $p['nombre'];
                }
            }
        } catch (Throwable) {
            // Sin base (pruebas) o sin tabla: se quedan los de config
        }

        return $areas;
    }

    /**
     * @param  array  $datos  ['subensambles' => [['nombre', 'por_mueble', 'piezas' => [['cantidad', 'procesos' => [...]], …]]]]
     * @param  array  $areas  ver areas()
     * @param  int  $muebles  cuántos muebles (1 = por mueble)
     */
    public static function calcular(array $datos, array $areas, int $muebles = 1): array
    {
        $porArea = [];
        foreach (self::ORDEN as $clave) {
            if (isset($areas[$clave])) {
                $porArea[$clave] = ['nombre' => $areas[$clave]['nombre'], 'minutos_pieza' => (float) $areas[$clave]['minutos'],
                    'suma' => (bool) ($areas[$clave]['suma'] ?? true), 'piezas' => 0, 'minutos' => 0.0, 'horas' => 0.0];
            }
        }

        $piezas = 0;
        $componentes = 0;
        $sinArea = 0;
        $subs = [];
        foreach ($datos['subensambles'] ?? [] as $s) {
            $porMueble = max(1, (int) ($s['por_mueble'] ?? 1));
            $sub = ['nombre' => $s['nombre'] ?? '', 'por_mueble' => $porMueble, 'piezas' => 0, 'minutos' => 0.0];
            foreach ($s['piezas'] ?? [] as $p) {
                $total = self::numero($p['cantidad'] ?? 0) * $porMueble * $muebles;
                $componentes++;
                $piezas += $total;
                $sub['piezas'] += $total;
                $procesos = array_values(array_intersect(self::ORDEN, $p['procesos'] ?? []));
                if (! array_filter($procesos, fn ($c) => $porArea[$c]['suma'] ?? false)) {
                    $sinArea++;
                }
                foreach ($procesos as $c) {
                    if (! isset($porArea[$c])) {
                        continue;
                    }
                    $porArea[$c]['piezas'] += $total;
                    $min = $total * $porArea[$c]['minutos_pieza'];
                    $porArea[$c]['minutos'] += $min;
                    if ($porArea[$c]['suma']) {
                        $sub['minutos'] += $min;
                    }
                }
            }
            $sub['horas'] = round($sub['minutos'] / 60, 2);
            $subs[] = $sub;
        }

        $minutos = 0.0;
        foreach ($subs as &$sub) {
            $sub['piezas'] = self::limpio($sub['piezas']);
        }
        unset($sub);
        foreach ($porArea as &$a) {
            $a['piezas'] = self::limpio($a['piezas']);
            $a['minutos'] = round($a['minutos'], 2);
            $a['horas'] = round($a['minutos'] / 60, 2);
            if ($a['suma']) {
                $minutos += $a['minutos'];
            }
        }
        unset($a);
        $horas = round($minutos / 60, 2);

        return [
            'muebles' => $muebles,
            'piezas' => self::limpio($piezas),
            'componentes' => $componentes,
            'sin_area' => $sinArea,
            'minutos' => round($minutos, 2),
            'horas' => $horas,
            'turnos' => self::turnos($horas),
            'por_area' => $porArea,
            'subensambles' => $subs,
        ];
    }

    public static function turnos(float $horas): float
    {
        $porTurno = (float) config('sula.horas_por_turno', 8) ?: 8.0;

        return round($horas / $porTurno, 2);
    }

    /** "2.47 h" · "41.8 h" (máximo 2 decimales, sin ceros de más). */
    public static function horas(float $h): string
    {
        return rtrim(rtrim(number_format($h, 2, '.', ','), '0'), '.').' h';
    }

    /** "4.29 min" */
    public static function minutos(float $m): string
    {
        return rtrim(rtrim(number_format($m, 2, '.', ','), '0'), '.').' min';
    }

    public static function numero(mixed $v): float
    {
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $v = str_replace(',', '', trim((string) $v));

        return is_numeric($v) ? (float) $v : 0.0;
    }

    private static function limpio(float $n): int|float
    {
        return floor($n) == $n ? (int) $n : round($n, 2);
    }
}
