<?php

namespace App\Matriz\Salidas;

use App\Models\Matriz;
use App\Models\Pedido;

/**
 * v0.7.1 §3: UNA sola fuente de datos para la Orden de producción (planta), en Excel y en PDF.
 * Sale de DatosDespiece (mismas cuentas, mismos números) y se queda solo con lo que necesita planta:
 * modelo, descripción, material, página, medidas, cantidad total y por qué áreas pasa cada pieza.
 * Las notas de corte largas no van aquí: ya están en el despiece de ingeniería.
 */
final class DatosOrden
{
    public static function deMatriz(Matriz $m, int $muebles = 1): array
    {
        return self::desde(DatosDespiece::deMatriz($m, $muebles));
    }

    public static function dePedido(Pedido $p): array
    {
        return self::desde(DatosDespiece::dePedido($p));
    }

    public static function desde(array $d): array
    {
        $modelos = [];
        foreach ($d['modelos'] as $m) {
            $grupos = [];
            foreach ($m['grupos'] as $g) {
                $grupos[] = [
                    'codigo' => $g['codigo'],
                    'nombre' => $g['nombre'],
                    'por_mueble' => $g['por_mueble'],
                    'filas' => array_map(fn ($f) => [
                        'codigo' => $f['codigo'],
                        'descripcion' => $f['descripcion'],
                        'material' => $f['material'],
                        'pagina' => $f['pagina'],
                        'largo' => $f['largo'],
                        'ancho' => $f['ancho'],
                        'total' => $f['total'],
                        'pasa' => array_map(fn ($n) => $n !== null, $f['areas']),   // clave del área → ¿pasa?
                        'sin_area' => $f['sin_area'],
                    ], $g['filas']),
                ];
            }
            $modelos[] = ['clave' => $m['clave'], 'modelo' => $m['modelo'], 'cantidad' => $m['cantidad'], 'version' => $m['version'],
                'piezas' => $m['piezas'], 'horas' => $m['horas'], 'grupos' => $grupos];
        }

        return [
            'tipo' => $d['tipo'],
            'titulo' => 'ORDEN DE PRODUCCIÓN',
            'clave' => $d['clave'],
            'modelo' => $d['modelo'],
            'cliente' => $d['cliente'],
            'version' => $d['version'],
            'estado' => $d['estado'],
            'por_revisar' => $d['por_revisar'],
            'pedido' => $d['pedido'],
            'orden' => $d['orden'],
            'entrega' => $d['entrega'],
            'referencia' => $d['referencia'],
            'muebles' => $d['muebles'],
            'generado' => $d['generado'],
            'areas' => $d['areas'],
            'columnas' => $d['columnas'],
            'modelos' => $modelos,
            'por_area' => $d['por_area'],
            'piezas' => $d['piezas'],
            'minutos' => $d['minutos'],
            'horas' => $d['horas'],
            'turnos' => $d['turnos'],
            'horas_por_turno' => $d['horas_por_turno'],
            'avisos' => $d['avisos'],
            'archivo' => 'ORDEN DE PRODUCCION '.$d['base'],
        ];
    }

    /**
     * Columnas de áreas que se imprimen: las seis del taller siempre; Soldar solo si alguna pieza pasa por ahí.
     */
    public static function columnasImpresas(array $d): array
    {
        return array_values(array_filter($d['columnas'], fn ($c) => $c !== 'SOLDAR' || ($d['por_area'][$c]['piezas'] ?? 0) > 0));
    }
}
