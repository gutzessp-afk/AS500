<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Fechas seguras con null (v0.7 §3.6): sin fecha → "Sin fecha"; nunca se calculan días contra 1970.
 */
final class Fechas
{
    private const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /**
     * Lee una fecha escrita por una persona o un PDF. En México el día va primero:
     * "03/12/2026" → 3 de diciembre. También "2026-12-03", "3-12-2026" y "3/12/26". Lo que no se entiende → null.
     */
    public static function leer(mixed $texto): ?CarbonImmutable
    {
        if ($texto instanceof DateTimeInterface) {
            return CarbonImmutable::instance($texto)->startOfDay();
        }
        $t = trim((string) $texto);
        if ($t === '') {
            return null;
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $t, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $t, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $a = $a < 100 ? 2000 + $a : $a;
        } else {
            return null;
        }
        if (! checkdate($mes, $d, $a) || $a < 2000 || $a > 2100) {
            return null;
        }

        return CarbonImmutable::create($a, $mes, $d)->startOfDay();
    }

    /** "03 dic" (o "03 dic 2027" si no es de este año). Sin fecha → "Sin fecha". */
    public static function corta(?DateTimeInterface $f): string
    {
        if ($f === null) {
            return 'Sin fecha';
        }
        $c = CarbonImmutable::instance($f);
        $texto = $c->format('d').' '.self::MESES[$c->month - 1];

        return $c->year === today()->year ? $texto : $texto.' '.$c->year;
    }

    /** Días que faltan (negativo = atrasado). Sin fecha → null. */
    public static function dias(?DateTimeInterface $f, ?CarbonInterface $hoy = null): ?int
    {
        if ($f === null) {
            return null;
        }
        $hoy = CarbonImmutable::instance($hoy ?? today())->startOfDay();

        return (int) $hoy->diffInDays(CarbonImmutable::instance($f)->startOfDay(), false);
    }

    /** "faltan 4 días" · "es hoy" · "atrasado 4 días" · "Sin fecha". Si ya terminó, no dice nada de atraso. */
    public static function faltan(?DateTimeInterface $f, bool $terminado = false, ?CarbonInterface $hoy = null): string
    {
        $d = self::dias($f, $hoy);
        if ($d === null) {
            return 'Sin fecha';
        }
        if ($terminado) {
            return '';
        }

        return match (true) {
            $d === 0 => 'es hoy',
            $d === 1 => 'falta 1 día',
            $d > 1 => "faltan {$d} días",
            $d === -1 => 'atrasado 1 día',
            default => 'atrasado '.abs($d).' días',
        };
    }

    /** "11 dic · faltan 4 días" · "Sin fecha". */
    public static function entrega(?DateTimeInterface $f, bool $terminado = false): string
    {
        if ($f === null) {
            return 'Sin fecha';
        }
        $resto = self::faltan($f, $terminado);

        return self::corta($f).($resto !== '' ? ' · '.$resto : '');
    }
}
