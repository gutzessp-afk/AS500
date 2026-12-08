{{-- Estado del despiece de un plano. Uso: <x-chip-despiece :despiece="$d" /> --}}
@props(['despiece' => null])
@php
    [$texto, $clase] = match ($despiece?->estado) {
        null => ['Sin despiece', 'text-tenue'],
        'LEYENDO' => ['Leyendo con IA', 'text-info'],
        'BORRADOR' => ['En revisión', 'text-alerta'],
        'APROBADO' => ['Aprobado', 'text-ok'],
        'REEMPLAZADO' => ['Reemplazado', 'text-tenue'],
        'ERROR' => ['Error de IA', 'text-peligro'],
        default => [$despiece->estado, 'text-tenue'],
    };
@endphp
<span {{ $attributes->class(['chip', $clase]) }}>
    <span class="size-1.5 rounded-full bg-current"></span>{{ $texto }}@if ($despiece) <span class="opacity-60">v{{ $despiece->version }}</span>@endif
</span>
