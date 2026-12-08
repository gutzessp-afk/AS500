{{-- Barras verticales con degradado rojo; la última (mes actual) va fuerte.
     Uso: <x-barras-mes :meses="[['etiqueta' => 'Jul', 'valor' => 12.5], …]" /> --}}
@props(['meses' => []])
@php $max = max(0.0001, (float) collect($meses)->max('valor')); $ultimo = count($meses) - 1; @endphp
<div class="absolute inset-x-5 bottom-3 flex h-[110px] items-end justify-between gap-3">
    @foreach ($meses as $i => $m)
        @php $alto = $m['valor'] > 0 ? max(14, $m['valor'] * 100 / $max) : 10; @endphp
        <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5" title="{{ $m['etiqueta'] }}: {{ number_format($m['valor'], 1) }} h">
            <div @class(['w-full max-w-9 rounded-t-xl rounded-b-md',
                         'bg-gradient-to-b from-sula-2 to-sula shadow-rojo' => $i === $ultimo,
                         'bg-gradient-to-b from-sula-borde to-sula-suave' => $i !== $ultimo])
                 style="height: {{ $alto }}%"></div>
            <span class="text-[11px] text-tenue">{{ $m['etiqueta'] }}</span>
        </div>
    @endforeach
</div>
