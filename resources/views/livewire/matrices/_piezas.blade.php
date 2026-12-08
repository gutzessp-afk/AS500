{{-- Piezas de una matriz agrupadas por subensamble. $editable = casillas de áreas que se pueden cambiar.
     $datos, $areas, $editable, $muebles (multiplica el total), $soloArea (opcional: solo las piezas que pasan por esa área) --}}
@php
    use App\Matriz\CalculoMatriz;
    $claves = array_values(array_filter(CalculoMatriz::ORDEN, fn ($c) => isset($areas[$c])));
    $soloArea ??= null;
    $muebles ??= 1;
@endphp
<div class="overflow-x-auto">
    <table class="tabla min-w-[1100px]">
        <thead>
        <tr>
            <th>Descripción</th><th>Material</th><th class="text-right">Cant.</th><th class="text-right">Total</th><th class="text-right">Largo</th><th class="text-right">Ancho</th><th class="text-center">Pág.</th>
            @foreach ($claves as $c)<th class="text-center" title="{{ $areas[$c]['nombre'] }}: {{ CalculoMatriz::minutos($areas[$c]['minutos']) }} por pieza">{{ $areas[$c]['nombre'] }}{{ $areas[$c]['suma'] ? '' : ' *' }}</th>@endforeach
        </tr>
        </thead>
        <tbody>
        @foreach ($datos['subensambles'] ?? [] as $si => $s)
            @php
                $pm = max(1, (int) ($s['por_mueble'] ?? 1));
                $piezas = collect($s['piezas'])->filter(fn ($p) => ! $soloArea || in_array($soloArea, $p['procesos'] ?? [], true));
            @endphp
            @continue($piezas->isEmpty())
            <tr><td colspan="{{ 7 + count($claves) }}" class="bg-[#f1f1f2] font-semibold">{{ $s['nombre'] }} · ×{{ $pm }} por mueble</td></tr>
            @foreach ($piezas as $pi => $p)
                @php $procesos = $p['procesos'] ?? []; $total = CalculoMatriz::numero($p['cantidad'] ?? 0) * $pm * $muebles; @endphp
                <tr wire:key="pz-{{ $si }}-{{ $pi }}">
                    <td class="font-medium">{{ $p['descripcion'] }}
                        @if ($p['notas'] ?? '')<span class="block text-sm font-normal text-texto-2">{{ $p['notas'] }}</span>@endif
                        @if (! array_diff($procesos, ['SOLDAR']))<span class="block text-sm font-normal text-texto-2">No pasa por áreas</span>@endif
                    </td>
                    <td class="text-[15px]">{{ $p['material'] ?? '' }}</td>
                    <td class="cifras text-right">{{ $p['cantidad'] ?? '—' }}</td>
                    <td class="cifras text-right font-semibold">{{ $total + 0 }}</td>
                    <td class="cifras text-right">{{ $p['largo'] ?? '' }}</td>
                    <td class="cifras text-right">{{ $p['ancho'] ?? '' }}</td>
                    <td class="text-center">{{ $p['pagina'] ?? '' }}</td>
                    @foreach ($claves as $c)
                        <td class="text-center">
                            @if ($editable)
                                <input type="checkbox" class="size-5 accent-rojo" @checked(in_array($c, $procesos, true))
                                       wire:click="cambiarArea({{ $si }}, {{ $pi }}, '{{ $c }}', $event.target.checked)"
                                       aria-label="{{ $p['descripcion'] }} pasa por {{ $areas[$c]['nombre'] }}">
                            @else
                                {!! in_array($c, $procesos, true) ? '<span class="font-semibold text-negro">✓</span>' : '<span class="text-texto-2">—</span>' !!}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
</div>
