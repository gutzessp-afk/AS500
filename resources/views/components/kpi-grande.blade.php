{{-- Tarjeta grande de indicador (236 px de alto, radio 24): título, ícono en cuadrito,
     número + unidad, línea de cambio y un dibujo abajo (slot).
     Uso:
     <x-kpi-grande titulo="Horas de proceso este mes" icono="calendario" valor="86.4" unidad="h"
                   cambio="8.2%" cambio-texto="vs noviembre" tono-cambio="rojo" :enlace="route('matriz')">
         <x-barras-mes :meses="$meses" />
     </x-kpi-grande>
     tono-icono: sula (cuadrito rojo) · ok (verde) · normal --}}
@props(['titulo', 'icono' => 'grafica', 'valor', 'unidad' => null, 'cambio' => null, 'cambioTexto' => null,
        'tonoCambio' => 'rojo', 'tonoIcono' => 'normal', 'enlace' => null, 'vacio' => false])
@php
    $cuadrito = match ($tonoIcono) {
        'sula' => 'border-sula-borde bg-sula-suave text-sula',
        'ok' => 'border-ok/20 bg-ok/5 text-ok',
        default => 'border-borde bg-white text-texto',
    };
@endphp
<section {{ $attributes->class('relative flex h-[236px] flex-col overflow-hidden rounded-tarjeta border border-borde bg-white shadow-suave') }}>
    <div class="flex items-start justify-between gap-3 px-5 pt-5">
        <h3 class="text-[14.5px] font-medium text-texto">{{ $titulo }}</h3>
        @if ($enlace)
            <a href="{{ $enlace }}" wire:navigate class="grid size-10 shrink-0 place-items-center rounded-xl border {{ $cuadrito }} transition hover:border-tenue-2" aria-label="Ver {{ $titulo }}"><x-icono :nombre="$icono" class="size-[18px]" /></a>
        @else
            <span class="grid size-10 shrink-0 place-items-center rounded-xl border {{ $cuadrito }}"><x-icono :nombre="$icono" class="size-[18px]" /></span>
        @endif
    </div>
    <div class="px-5">
        <p @class(['cifras text-[38px] leading-none font-semibold tracking-tight', 'text-tinta' => ! $vacio, 'text-tenue-2' => $vacio])>{{ $valor }}@if ($unidad)<span class="ml-1.5 text-xl font-normal text-tenue">{{ $unidad }}</span>@endif{{ $junto ?? '' }}</p>
        @if ($cambio !== null || $cambioTexto)
            <p class="mt-2 truncate text-[13px] text-tenue">
                @if ($cambio !== null)<span @class(['font-semibold', 'text-sula' => $tonoCambio === 'rojo', 'text-ok' => $tonoCambio === 'verde'])>↑ {{ $cambio }}</span>@endif
                {{ $cambioTexto }}
            </p>
        @endif
    </div>
    <div class="relative mt-auto min-h-0 flex-1">{{ $slot }}</div>
</section>
