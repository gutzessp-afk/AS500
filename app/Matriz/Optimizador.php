<?php

namespace App\Matriz;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Plan de corte de tubo (corte en una dimensión), "primer ajuste decreciente":
 * lo que hace el taller a mano.
 *   - Piezas de mayor a menor. Cada pieza ocupa largo + disco.
 *   - Cada barra nueva pierde el despunte al inicio (escuadrar la punta).
 *   - Cada pieza va en la PRIMERA barra donde quepa; si no cabe, se abre una barra nueva.
 *   - Retazos (Parte B): se prueban antes que las barras, del más corto al más largo, y no llevan despunte.
 *   - Sobrante ≥ retazo mínimo → RETAZO (al inventario al cerrar) · menor → DESPERDICIO · cero → NADA.
 * Todo con BigDecimal (escala 2). NO toca la base de datos.
 */
final class Optimizador
{
    /**
     * @param  array<array{codigo: string, largo_mm: string}>  $piezas  una entrada por pieza física
     * @param  array{barra_mm: int|string, disco_mm: int|string, despunte_mm: int|string, retazo_minimo_mm: int|string}  $p
     * @param  array<array{id: int, codigo: string, largo_mm: string}>  $retazos
     */
    public static function acomodar(array $piezas, array $p, array $retazos = []): array
    {
        $barra = BigDecimal::of((string) $p['barra_mm']);
        $disco = BigDecimal::of((string) $p['disco_mm']);
        $despunte = BigDecimal::of((string) $p['despunte_mm']);
        $minimo = BigDecimal::of((string) $p['retazo_minimo_mm']);
        $utilBarra = $barra->minus($despunte);

        usort($piezas, fn ($a, $b) => BigDecimal::of((string) $b['largo_mm'])->compareTo(BigDecimal::of((string) $a['largo_mm'])) ?: strcmp($a['codigo'], $b['codigo']));

        // Contenedores: primero los retazos (del más corto al más largo), luego las barras que se vayan abriendo
        usort($retazos, fn ($a, $b) => BigDecimal::of((string) $a['largo_mm'])->compareTo(BigDecimal::of((string) $b['largo_mm'])));
        $retazosAbiertos = array_map(fn ($r) => [
            'origen' => 'RETAZO', 'retazo_id' => $r['id'], 'codigo' => $r['codigo'] ?? null, 'largo' => BigDecimal::of((string) $r['largo_mm']),
            'libre' => BigDecimal::of((string) $r['largo_mm']), 'cortes' => [],
        ], $retazos);
        $barras = [];

        foreach ($piezas as $pieza) {
            $largo = BigDecimal::of((string) $pieza['largo_mm']);
            if ($largo->isLessThanOrEqualTo(0)) {
                continue;
            }
            $ocupa = $largo->plus($disco);
            if ($ocupa->isGreaterThan($utilBarra)) {
                throw new ErrorMatriz("La pieza {$pieza['codigo']} mide {$largo} mm y la barra solo {$barra} mm.");
            }
            $corte = ['codigo' => $pieza['codigo'], 'largo_mm' => (string) $largo->toScale(2, RoundingMode::HalfUp)];

            foreach ($retazosAbiertos as $i => $r) {
                if ($ocupa->isLessThanOrEqualTo($r['libre'])) {
                    $retazosAbiertos[$i]['libre'] = $r['libre']->minus($ocupa);
                    $retazosAbiertos[$i]['cortes'][] = $corte;

                    continue 2;
                }
            }
            foreach ($barras as $i => $b) {
                if ($ocupa->isLessThanOrEqualTo($b['libre'])) {
                    $barras[$i]['libre'] = $b['libre']->minus($ocupa);
                    $barras[$i]['cortes'][] = $corte;

                    continue 2;
                }
            }
            $barras[] = ['origen' => 'BARRA', 'retazo_id' => null, 'codigo' => null, 'largo' => $barra, 'libre' => $utilBarra->minus($ocupa), 'cortes' => [$corte]];
        }

        $usados = array_values(array_filter($retazosAbiertos, fn ($r) => $r['cortes']));
        $util = BigDecimal::zero();
        $desperdicio = BigDecimal::zero();
        $neto = BigDecimal::zero();
        $salida = [];
        foreach ([...$usados, ...$barras] as $b) {
            $sobra = $b['libre'];
            $tipo = $sobra->isZero() ? 'NADA' : ($sobra->isGreaterThanOrEqualTo($minimo) ? 'RETAZO' : 'DESPERDICIO');
            if ($tipo === 'RETAZO') {
                $util = $util->plus($sobra);
            } elseif ($tipo === 'DESPERDICIO') {
                $desperdicio = $desperdicio->plus($sobra);
            }
            foreach ($b['cortes'] as $c) {
                $neto = $neto->plus(BigDecimal::of($c['largo_mm']));
            }
            $salida[] = [
                'origen' => $b['origen'],
                'retazo_id' => $b['retazo_id'],
                'retazo_codigo' => $b['codigo'],
                'largo_mm' => (string) $b['largo']->toScale(2, RoundingMode::HalfUp),
                'cortes' => $b['cortes'],
                'sobrante_mm' => (string) $sobra->toScale(2, RoundingMode::HalfUp),
                'sobrante_tipo' => $tipo,
            ];
        }

        return [
            'barras' => $salida,
            'barras_nuevas' => count($barras),
            'retazos_usados' => array_column($usados, 'retazo_id'),
            'sobrante_util_mm' => (string) $util->toScale(2, RoundingMode::HalfUp),
            'desperdicio_mm' => (string) $desperdicio->toScale(2, RoundingMode::HalfUp),
            'neto_mm' => (string) $neto->toScale(2, RoundingMode::HalfUp),
            'cortes' => array_sum(array_map(fn ($b) => count($b['cortes']), $salida)),
        ];
    }
}
