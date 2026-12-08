{{-- Una fila por área: Área | Piezas | Horas. $porArea, $areas, $piezas, $horas; si existe $verArea (Livewire) sale el botón "Ver piezas". --}}
@php use App\Matriz\CalculoMatriz; $verArea ??= false; @endphp
<div class="caja mt-4 overflow-hidden">
    <table class="tabla tabla-tarjetas">
        <thead><tr><th>Área</th><th>Piezas</th><th>Minutos por pieza</th><th>Horas</th>@if ($verArea)<th><span class="sr-only">Ver</span></th>@endif</tr></thead>
        <tbody>
        @foreach (CalculoMatriz::ORDEN as $c)
            @continue(! isset($porArea[$c]))
            @php $a = $porArea[$c]; @endphp
            <tr>
                <td data-titulo="Área" class="font-semibold">{{ $a['nombre'] }}
                    @if (! $a['suma'])<span class="block text-sm font-normal text-ambar">Falta definir a qué área se suma</span>@endif</td>
                <td data-titulo="Piezas" class="cifras">{{ number_format($a['piezas']) }}</td>
                <td data-titulo="Min. por pieza" class="cifras">{{ CalculoMatriz::minutos($a['minutos_pieza']) }}</td>
                <td data-titulo="Horas" class="cifras">{{ $a['suma'] ? CalculoMatriz::horas($a['horas']) : '—' }}</td>
                @if ($verArea)<td class="text-right">@if ($a['piezas'])<button type="button" class="boton" wire:click="verArea('{{ $c }}')">Ver piezas</button>@endif</td>@endif
            </tr>
        @endforeach
        <tr class="font-semibold">
            <td data-titulo="Área">Total</td><td data-titulo="Piezas" class="cifras">{{ number_format($piezas) }}</td><td></td>
            <td data-titulo="Horas" class="cifras">{{ CalculoMatriz::horas($horas) }}</td>@if ($verArea)<td></td>@endif
        </tr>
        </tbody>
    </table>
</div>
