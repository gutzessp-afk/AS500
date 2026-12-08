{{-- Guía ①②③ (Matrices de corte y asistente de Pedidos).
     <x-guia-pasos :pasos="['Sube la matriz de ingeniería', 'Revisa piezas y áreas', 'Aprueba']" :actual="2" />
     :actual = paso en el que va (1, 2, 3) o null si solo es informativa. --}}
@props(['pasos', 'actual' => null])
<ol {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-2 text-base') }}>
    @foreach ($pasos as $i => $paso)
        @php $n = $i + 1; $hecho = $actual && $n < $actual; $ahora = $actual === $n; @endphp
        <li class="flex items-center gap-2.5">
            <span @class([
                'grid size-8 shrink-0 place-items-center rounded-full text-[15px] font-semibold',
                'bg-rojo text-white' => $ahora,
                'bg-verde-suave text-verde' => $hecho,
                'border border-borde bg-white text-texto-2' => ! $ahora && ! $hecho,
            ])>{{ $hecho ? '✓' : $n }}</span>
            <span @class(['font-semibold text-negro' => $ahora || ! $actual, 'text-texto-2' => $actual && ! $ahora])>{{ $paso }}</span>
        </li>
        @if (! $loop->last)<li aria-hidden="true" class="text-texto-2">→</li>@endif
    @endforeach
</ol>
