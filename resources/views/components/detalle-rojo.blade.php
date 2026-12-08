{{-- Tarjeta en degradado rojo (radio 24) con tarjetas de vidrio.
     Slots: encabezado (rejilla de 3 columnas), el contenido (tarjetas .vidrio), pie (totales) y botones. --}}
<div {{ $attributes->class('degradado-rojo relative overflow-hidden rounded-tarjeta p-5 text-white shadow-rojo sm:p-7') }}>
    @isset($encabezado)
        <div class="grid gap-5 md:grid-cols-[1.3fr_1fr_1fr]">{{ $encabezado }}</div>
    @endisset
    <div class="mt-6">{{ $slot }}</div>
    @if (isset($pie) || isset($botones))
        <div class="mt-6 flex flex-wrap items-end justify-between gap-4 border-t border-white/20 pt-5">
            <div class="flex flex-wrap gap-x-8 gap-y-2">{{ $pie ?? '' }}</div>
            <div class="flex flex-wrap items-center gap-2.5">{{ $botones ?? '' }}</div>
        </div>
    @endif
</div>
