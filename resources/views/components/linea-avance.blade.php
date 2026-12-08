{{-- Línea SVG con área rojiza y puntos blancos con borde rojo (avance por día).
     Uso: <x-linea-avance :valores="[3, 5, 9, 12, …]" /> (acumulados, de más viejo a más nuevo) --}}
@props(['valores' => []])
@php
    $v = array_values($valores);
    $n = count($v);
    $max = max(1, $n ? max($v) : 1);
    $ancho = 300; $alto = 100;
    $pts = [];
    foreach ($v as $i => $y) {
        $pts[] = [round($n > 1 ? $i * $ancho / ($n - 1) : $ancho, 1), round($alto - 8 - ($y / $max) * ($alto - 22), 1)];
    }
    $linea = collect($pts)->map(fn ($p) => $p[0].','.$p[1])->implode(' ');
@endphp
<svg viewBox="0 0 {{ $ancho }} {{ $alto }}" preserveAspectRatio="none" class="absolute inset-x-0 bottom-0 h-[110px] w-full" aria-hidden="true">
    <defs>
        <linearGradient id="area-avance" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="#d7141a" stop-opacity="0.16" />
            <stop offset="1" stop-color="#d7141a" stop-opacity="0" />
        </linearGradient>
    </defs>
    @if ($n > 1)
        <polygon points="0,{{ $alto }} {{ $linea }} {{ $ancho }},{{ $alto }}" fill="url(#area-avance)" />
        <polyline points="{{ $linea }}" fill="none" stroke="#d7141a" stroke-width="2" vector-effect="non-scaling-stroke" />
    @else
        <line x1="0" y1="{{ $alto - 10 }}" x2="{{ $ancho }}" y2="{{ $alto - 10 }}" stroke="#e7e6e2" stroke-width="2" stroke-dasharray="4 4" vector-effect="non-scaling-stroke" />
    @endif
</svg>
{{-- Los puntos van en HTML para que no se deformen con el preserveAspectRatio="none" --}}
@if ($n > 1)
    <div class="pointer-events-none absolute inset-x-0 bottom-0 h-[110px]">
        @foreach ($pts as $i => $p)
            @if ($i > 0 && $i % max(1, intdiv($n, 8)) === 0)
                <span class="absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-sula bg-white"
                      style="left: {{ $p[0] * 100 / $ancho }}%; top: {{ $p[1] * 100 / $alto }}%"></span>
            @endif
        @endforeach
    </div>
@endif
