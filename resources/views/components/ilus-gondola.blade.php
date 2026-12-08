{{-- Ilustración SVG de una góndola con cajas (sin fotos). $nivel (0 a 1) pinta de rojo más o menos cajas. --}}
@props(['nivel' => 0.5, 'etiqueta' => null])
@php
    $cajas = [
        [14, 18, 26, 18], [46, 24, 18, 12], [70, 16, 30, 20], [106, 22, 22, 14],
        [14, 52, 34, 14], [54, 50, 18, 16], [78, 54, 30, 12], [114, 50, 20, 16],
        [14, 82, 20, 16], [40, 86, 32, 12], [78, 80, 20, 18], [104, 84, 30, 14],
    ];
    $rojas = (int) round(count($cajas) * max(0, min(1, $nivel)));
    $orden = [0, 6, 10, 3, 8, 1, 5, 11, 2, 9, 4, 7];
    $esRoja = array_flip(array_slice($orden, 0, $rojas));
@endphp
<svg viewBox="0 0 220 112" class="absolute bottom-0 left-4 h-[118px] w-auto" aria-hidden="true">
    {{-- repisas y postes --}}
    <rect x="6" y="6" width="4" height="102" rx="1" fill="#2e2e33" />
    <rect x="140" y="6" width="4" height="102" rx="1" fill="#2e2e33" />
    @foreach ([38, 70, 100] as $y)
        <rect x="8" y="{{ $y }}" width="134" height="3" rx="1" fill="#a1a1aa" />
    @endforeach
    <rect x="2" y="104" width="146" height="6" rx="2" fill="#17171a" />
    @foreach ($cajas as $i => [$x, $y, $w, $h])
        <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" rx="2"
              fill="{{ isset($esRoja[$i]) ? ($i % 3 === 0 ? '#d7141a' : '#ef8a8d') : ($i % 2 ? '#e7e6e2' : '#d4d4d8') }}" />
    @endforeach
    {{-- pila de lámina a un lado --}}
    <rect x="164" y="98" width="46" height="8" rx="2" fill="#a1a1aa" />
    <rect x="166" y="90" width="42" height="7" rx="2" fill="#71717a" />
    <rect x="168" y="82" width="38" height="7" rx="2" fill="#d7141a" />
    @if ($etiqueta)
        <text x="187" y="76" text-anchor="middle" font-size="8" font-weight="600" fill="#71717a">{{ $etiqueta }}</text>
    @endif
</svg>
