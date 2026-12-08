{{-- Indicador chico (tarjeta blanca). Uso:
     <x-kpi icono="carpeta" titulo="Planos" :valor="1000" detalle="en 56 carpetas" tono="sula" unidad="h" />
     tono: sula · ok · alerta · info · peligro · tenue · negro (la tarjeta entera en negro) --}}
@props(['icono' => 'grafica', 'titulo', 'valor', 'unidad' => null, 'detalle' => null, 'tono' => 'tenue', 'destacado' => false])
@php
    $tonos = [
        'sula' => 'bg-sula-suave text-sula',
        'peligro' => 'bg-sula-suave text-sula',
        'ok' => 'bg-ok/10 text-ok',
        'alerta' => 'bg-alerta/10 text-alerta',
        'info' => 'bg-borde-2 text-texto',
        'tenue' => 'bg-borde-2 text-tenue',
        'negro' => 'bg-white/10 text-white',
    ];
    $negro = $tono === 'negro';
@endphp
<div {{ $attributes->class([
    'rounded-tarjeta border p-4 shadow-suave transition',
    'border-tinta bg-tinta text-white' => $negro,
    'border-sula-borde bg-white ring-2 ring-sula/10' => $destacado && ! $negro,
    'border-borde bg-white' => ! $destacado && ! $negro,
]) }}>
    <div class="flex items-center justify-between gap-3">
        <p @class(['truncate text-[13px] font-medium', 'text-white/80' => $negro, 'text-texto/80' => ! $negro])>{{ $titulo }}</p>
        <span class="grid size-8 shrink-0 place-items-center rounded-xl {{ $tonos[$tono] ?? $tonos['tenue'] }}">
            <x-icono :nombre="$icono" class="size-4" />
        </span>
    </div>
    <p class="cifras mt-2 truncate text-[28px] leading-none font-semibold tracking-tight">{{ $valor }}@if ($unidad)<span @class(['ml-1 text-base font-medium', 'text-white/60' => $negro, 'text-tenue' => ! $negro])>{{ $unidad }}</span>@endif</p>
    @if ($detalle)<p @class(['mt-1.5 truncate text-xs', 'text-white/60' => $negro, 'text-tenue' => ! $negro])>{{ $detalle }}</p>@endif
    {{ $slot }}
</div>
