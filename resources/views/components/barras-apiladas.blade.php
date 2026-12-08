{{-- Carga de trabajo por proceso: una barra por día con una capa por proceso (en horas).
     Uso: <x-barras-apiladas :dias="$dias" :procesos="$procesos" />
       $dias     = [['etiqueta' => 'Lu 7', 'hoy' => false, 'futuro' => true, 'horas' => ['LAMINA' => 2.5, …]], …]
       $procesos = ['LAMINA' => ['nombre' => 'Lámina', 'color' => '#17171a', 'segundos' => '40.2'], …] --}}
@props(['dias' => [], 'procesos' => []])
@php
    $max = max(0.0001, (float) collect($dias)->map(fn ($d) => array_sum($d['horas']))->max());
    $hayDatos = collect($dias)->sum(fn ($d) => array_sum($d['horas'])) > 0;
@endphp
<div {{ $attributes }}>
    <div class="flex flex-wrap gap-x-4 gap-y-1.5">
        @foreach ($procesos as $p)
            <span class="flex items-center gap-1.5 text-xs text-tenue">
                <span class="size-2.5 rounded-full" style="background: {{ $p['color'] }}"></span>
                {{ $p['nombre'] }} <span class="text-tenue-2">{{ $p['segundos'] ? rtrim(rtrim($p['segundos'], '0'), '.').' s/pza' : 'sin tiempo' }}</span>
            </span>
        @endforeach
    </div>
    <div class="relative mt-4 flex h-44 items-end gap-1.5 sm:gap-2">
        @unless ($hayDatos)
            <p class="absolute inset-0 grid place-items-center text-sm text-tenue">Sin matrices programadas en estos días.</p>
        @endunless
        @foreach ($dias as $d)
            @php $total = array_sum($d['horas']); @endphp
            <div class="group relative flex h-full flex-1 flex-col items-center justify-end gap-1.5">
                <div @class(['flex w-full max-w-8 flex-col-reverse overflow-hidden rounded-lg', 'opacity-55' => $d['futuro'] && ! $d['hoy']])
                     style="height: {{ $total > 0 ? max(4, $total * 100 / $max) : 2 }}%; {{ $total > 0 ? '' : 'background:#e7e6e2' }}">
                    @foreach ($d['horas'] as $clave => $h)
                        @if ($h > 0)
                            <div style="height: {{ $h * 100 / $total }}%; background: {{ $procesos[$clave]['color'] ?? '#a1a1aa' }}"></div>
                        @endif
                    @endforeach
                </div>
                <span @class(['text-[10.5px] whitespace-nowrap', 'font-bold text-tinta' => $d['hoy'], 'text-tenue' => ! $d['hoy']])>{{ $d['etiqueta'] }}</span>
                @if ($total > 0)
                    {{-- Tooltip --}}
                    <div class="pointer-events-none absolute bottom-full z-10 mb-1 hidden w-40 rounded-xl bg-tinta p-2.5 text-[11px] text-white shadow-flota group-hover:block">
                        <p class="mb-1 font-semibold">{{ $d['etiqueta'] }} · {{ number_format($total, 2) }} h</p>
                        @foreach ($d['horas'] as $clave => $h)
                            @if ($h > 0)<p class="flex justify-between"><span>{{ $procesos[$clave]['nombre'] ?? $clave }}</span><span class="cifras">{{ number_format($h, 2) }} h</span></p>@endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
