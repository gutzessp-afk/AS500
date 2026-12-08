<?php

namespace App\Support;

/**
 * Estados en español simple (v0.7 §3.3). La base guarda el nombre técnico; la pantalla SOLO usa esto.
 *   <x-estado :valor="$matriz->estado" />  ·  Estado::etiqueta('LIBERADO') → "En producción"
 */
final class Estado
{
    /** técnico → [etiqueta, color] · color: ambar, verde, azul, negro, rojo, gris */
    private const MAPA = [
        // Matrices
        'BORRADOR' => ['Por revisar', 'ambar'],
        'EN_REVISION' => ['Por revisar', 'ambar'],
        'APROBADA' => ['Aprobada', 'verde'],
        'REEMPLAZADA' => ['Versión anterior', 'gris'],
        // Pedidos
        'NUEVO' => ['Nuevo', 'azul'],
        'CAPTURADO' => ['Nuevo', 'azul'],
        'LIBERADO' => ['En producción', 'negro'],
        'EN_PRODUCCION' => ['En producción', 'negro'],
        'TERMINADO' => ['Terminado', 'verde'],
        'CANCELADO' => ['Cancelado', 'gris'],
        'ATRASADO' => ['Atrasado', 'rojo'],
        // Despiece de un plano
        'SIN_DESPIECE' => ['Sin despiece', 'gris'],
        'LEYENDO' => ['Leyendo…', 'azul'],
        'SIN_APROBAR' => ['Por revisar', 'ambar'],
        'APROBADO' => ['Aprobado', 'verde'],
        'ERROR' => ['No se pudo leer', 'rojo'],
    ];

    public static function etiqueta(?string $estado): string
    {
        return self::MAPA[strtoupper((string) $estado)][0] ?? ucfirst(mb_strtolower(str_replace('_', ' ', (string) $estado)));
    }

    public static function color(?string $estado): string
    {
        return self::MAPA[strtoupper((string) $estado)][1] ?? 'gris';
    }

    /** Clases de Tailwind de la pastilla para cada color. */
    public static function clases(?string $estado): string
    {
        return match (self::color($estado)) {
            'ambar' => 'bg-ambar-suave text-ambar',
            'verde' => 'bg-verde-suave text-verde',
            'azul' => 'bg-azul-suave text-azul',
            'negro' => 'bg-negro text-white',
            'rojo' => 'bg-rojo text-white',
            default => 'bg-[#f1f1f2] text-texto-2',
        };
    }
}
