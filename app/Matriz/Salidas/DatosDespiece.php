<?php

namespace App\Matriz\Salidas;

use App\Matriz\CalculoMatriz;
use App\Matriz\FlujoMatrices;
use App\Models\Matriz;
use App\Models\Pedido;
use App\Pedidos\FlujoPedidos;
use Illuminate\Support\Str;

/**
 * v0.7.1 §3: UNA sola fuente de datos para el Despiece completo, en Excel y en PDF.
 * Aquí se hacen TODAS las cuentas (total por pieza, piezas y minutos por área, horas y turnos);
 * DespieceExcel y DespiecePdf solo pintan lo que trae este arreglo. Así los dos formatos dan siempre lo mismo.
 *
 * Las cuentas son las mismas que las fórmulas del Excel:
 *   total de la pieza = cantidad × subensambles por mueble × muebles
 *   piezas del área   = suma de los totales de las piezas que pasan por el área
 *   minutos del área  = redondear(piezas × minutos por pieza, 2) · horas = redondear(minutos / 60, 2)
 *   total             = suma de las áreas que suman (Soldar se cuenta pero no suma) · turnos = horas / horas por turno
 */
final class DatosDespiece
{
    /** Despiece de una matriz para n muebles (?muebles=n). */
    public static function deMatriz(Matriz $m, int $muebles = 1): array
    {
        $muebles = self::muebles($muebles);
        $modelo = ['clave' => $m->clave, 'modelo' => $m->modelo, 'cantidad' => $muebles, 'version' => $m->version, 'datos' => $m->datos ?? []];

        return self::armar([$modelo], [
            'tipo' => 'matriz',
            'clave' => $m->clave,
            'modelo' => $m->modelo,
            'cliente' => $m->cliente,
            'version' => $m->version,
            'estado' => $m->estado,
            'por_revisar' => $m->editable(),
            'pedido' => null,
            'orden' => null,
            'entrega' => null,
            'referencia' => null,
            'muebles' => $muebles,
            'avisos' => FlujoMatrices::avisos($m),
            'base' => $m->clave.' v'.$m->version,
        ]);
    }

    /** Despiece de un pedido. Si ya se liberó, sale de su foto (no cambia aunque luego cambie la matriz). */
    public static function dePedido(Pedido $p): array
    {
        $doc = FlujoPedidos::documento($p);
        $modelos = array_map(fn ($m) => ['clave' => $m['clave'], 'modelo' => $m['modelo'], 'cantidad' => (int) $m['cantidad'],
            'version' => $m['version'] ?? null, 'datos' => $m['datos'] ?? []], $doc['modelos'] ?? []);
        $faltan = array_values(array_unique(array_map(fn ($m) => $m['clave'], array_filter($doc['modelos'] ?? [], fn ($m) => empty($m['matriz_id'])))));

        return self::armar($modelos, [
            'tipo' => 'pedido',
            'clave' => count($modelos) === 1 ? $modelos[0]['clave'] : null,
            'modelo' => count($modelos) === 1 ? $modelos[0]['modelo'] : count($modelos).' modelos',
            'cliente' => $doc['cliente'] ?? $p->cliente,
            'version' => null,
            'estado' => $p->estado,
            'por_revisar' => false,   // un pedido solo usa matrices aprobadas
            'pedido' => $doc['pedido'] ?? $p->numero,
            'orden' => $doc['orden'] ?? $p->orden,
            'entrega' => $doc['entrega'] ?? $p->entrega?->toDateString(),
            'referencia' => $doc['referencia'] ?? $p->referencia,
            'muebles' => array_sum(array_column($modelos, 'cantidad')),
            'avisos' => $faltan ? ['Falta la matriz aprobada de: '.implode(', ', $faltan).'. Esas partidas no traen piezas.'] : [],
            'base' => ($doc['orden'] ?? $p->orden) ?: 'PEDIDO '.$p->numero,
        ]);
    }

    /** ?muebles=n: entero de 1 a 9999; cualquier otra cosa → 1. */
    public static function muebles(mixed $v): int
    {
        if (is_int($v) || (is_string($v) && preg_match('/^\d{1,4}$/', trim($v)))) {
            $n = (int) $v;

            return $n >= 1 && $n <= 9999 ? $n : 1;
        }

        return 1;
    }

    /** Nombre de archivo sin acentos ni caracteres raros (abre bien en Windows). */
    public static function nombreArchivo(string $texto, string $extension): string
    {
        $limpio = preg_replace('/[^A-Za-z0-9 ._-]+/', '-', Str::ascii($texto));
        $limpio = trim(preg_replace('/\s+/', ' ', $limpio), ' -.');

        return ($limpio ?: 'documento').'.'.$extension;
    }

    private static function armar(array $modelos, array $encabezado): array
    {
        $areas = CalculoMatriz::areas();
        $claves = array_values(array_filter(CalculoMatriz::ORDEN, fn ($c) => isset($areas[$c])));
        $porArea = [];
        foreach ($claves as $c) {
            $porArea[$c] = ['nombre' => $areas[$c]['nombre'], 'minutos_pieza' => round((float) $areas[$c]['minutos'], 4),
                'suma' => (bool) ($areas[$c]['suma'] ?? true), 'piezas' => 0, 'minutos' => 0.0, 'horas' => 0.0];
        }

        $salida = [];
        $soldar = false;
        foreach ($modelos as $m) {
            $corto = self::corto($m['clave']);
            $grupos = [];
            $piezasModelo = 0;
            $minutosModelo = 0.0;
            foreach ($m['datos']['subensambles'] ?? [] as $si => $s) {
                $pm = max(1, (int) ($s['por_mueble'] ?? 1));
                $filas = [];
                foreach ($s['piezas'] ?? [] as $pi => $p) {
                    $procesos = array_values(array_intersect($claves, $p['procesos'] ?? []));
                    $cantidad = is_numeric($p['cantidad'] ?? null) ? $p['cantidad'] + 0 : null;
                    $total = CalculoMatriz::numero($cantidad ?? 0) * $pm * $m['cantidad'];
                    $total = $total == (int) $total ? (int) $total : round($total, 2);
                    $porPieza = [];
                    $minutos = 0.0;
                    foreach ($claves as $c) {
                        $pasa = in_array($c, $procesos, true);
                        $porPieza[$c] = $pasa ? $total : null;
                        if ($pasa) {
                            $porArea[$c]['piezas'] += $total;
                            if ($porArea[$c]['suma']) {
                                $minutos += $total * $porArea[$c]['minutos_pieza'];
                            }
                            $soldar = $soldar || $c === 'SOLDAR';
                        }
                    }
                    $piezasModelo += $total;
                    $minutosModelo += $minutos;
                    $filas[] = [
                        'codigo' => sprintf('%s-%02d-%02d', $corto, $si, $pi + 1),
                        'descripcion' => (string) ($p['descripcion'] ?? ''),
                        'notas' => trim((string) ($p['notas'] ?? '')),
                        'material' => (string) ($p['material'] ?? ''),   // tal cual: vacío se queda vacío (nunca "COMPRA")
                        'cantidad' => $cantidad,
                        'por_mueble' => $pm,
                        'total' => $total,
                        'largo' => self::texto($p['largo'] ?? null),
                        'ancho' => self::texto($p['ancho'] ?? null),
                        'pagina' => $p['pagina'] ?? null,
                        'procesos' => $procesos,
                        'areas' => $porPieza,
                        'minutos' => round($minutos, 2),
                        'sin_area' => $procesos === [],
                    ];
                }
                $grupos[] = ['codigo' => sprintf('%s-%02d', $corto, $si), 'nombre' => (string) ($s['nombre'] ?? ''), 'por_mueble' => $pm,
                    'pagina' => $s['pagina'] ?? null, 'filas' => $filas];
            }
            $salida[] = ['clave' => $m['clave'], 'modelo' => $m['modelo'], 'cantidad' => $m['cantidad'], 'version' => $m['version'],
                'piezas' => $piezasModelo, 'horas' => round($minutosModelo / 60, 2), 'grupos' => $grupos];
        }

        $minutos = 0.0;
        $piezas = 0;
        foreach ($porArea as $c => &$a) {
            $a['minutos'] = round($a['piezas'] * $a['minutos_pieza'], 2);
            $a['horas'] = round($a['minutos'] / 60, 2);
            if ($a['suma']) {
                $minutos += $a['minutos'];
            }
        }
        unset($a);
        foreach ($salida as $m) {
            $piezas += $m['piezas'];
        }
        $horas = round($minutos / 60, 2);
        $avisos = $encabezado['avisos'];
        if ($soldar && ! array_filter($avisos, fn ($x) => str_starts_with($x, 'Soldar'))) {
            $avisos[] = 'Soldar se guarda pero no suma horas (falta definir a qué área se suma).';
        }

        return array_merge($encabezado, [
            'titulo' => 'DESPIECE COMPLETO',
            'generado' => now()->format('d/m/Y H:i'),
            'areas' => array_map(fn ($a) => ['nombre' => $a['nombre'], 'minutos_pieza' => $a['minutos_pieza'], 'suma' => $a['suma']], $porArea),
            'columnas' => $claves,
            'modelos' => $salida,
            'por_area' => $porArea,
            'piezas' => $piezas,
            'minutos' => round($minutos, 2),
            'horas' => $horas,
            'turnos' => CalculoMatriz::turnos($horas),
            'horas_por_turno' => (float) config('sula.horas_por_turno', 8) ?: 8.0,
            'avisos' => array_values(array_unique($avisos)),
            'archivo' => 'DESPIECE '.$encabezado['base'],
        ]);
    }

    /** "2-1-0072-0008" → "0008" (como el Excel de ingeniería). */
    public static function corto(string $clave): string
    {
        $partes = explode('-', $clave);

        return end($partes) ?: $clave;
    }

    private static function texto(mixed $v): string
    {
        return trim((string) ($v ?? ''));
    }
}
