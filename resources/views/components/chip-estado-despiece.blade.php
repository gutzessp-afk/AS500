@props(['estado' => 'SIN_DESPIECE'])
{{-- Estado del despiece de un plano: gris "Sin despiece", ámbar "Sin aprobar", verde "Aprobado" (+ Leyendo / Falló). --}}
@php
    [$clase, $texto] = match ($estado) {
        'APROBADO' => ['chip-ok', 'Aprobado'],
        'SIN_APROBAR' => ['chip-alerta', 'Sin aprobar'],
        'LEYENDO' => ['chip-negro', 'Leyendo…'],
        'ERROR' => ['chip-sula', 'No se pudo leer'],
        default => ['chip-gris', 'Sin despiece'],
    };
@endphp
<span {{ $attributes->class("chip {$clase} whitespace-nowrap") }}>{{ $texto }}</span>
