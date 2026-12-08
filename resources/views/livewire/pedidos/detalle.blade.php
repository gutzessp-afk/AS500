@php
    use App\Matriz\CalculoMatriz;
    use App\Support\Fechas;
    $p = $pedido;
    $atrasado = $p->atrasado();
    $areas = $doc['areas'];
@endphp
<div>
    <x-titulo :titulo="'Pedido '.$p->numero.($p->cliente ? ' · '.$p->cliente : '')" :atras="route('pedidos')">
        <x-slot:subtitulo>
            <x-estado :valor="$p->estadoVisible()" />
            @if ($p->referencia)<span>{{ $p->referencia }}</span><span>·</span>@endif
            <span>Orden: <strong class="font-mono text-negro">{{ $p->orden ?: 'se crea al liberar' }}</strong></span>
            <span>·</span>
            <span @class(['font-semibold text-rojo' => $atrasado])>Entrega: {{ Fechas::entrega($p->entrega, $p->estado === 'TERMINADO') }}</span>
            @if (in_array($p->estado, ['NUEVO', 'LIBERADO'], true))
                <button type="button" class="enlace text-base" wire:click="$toggle('cambiandoFecha')">Cambiar fecha</button>
            @endif
        </x-slot:subtitulo>
    </x-titulo>

    @if ($mensaje)<div class="aviso-ok mb-4">{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif

    @if ($cambiandoFecha)
        <form wire:submit="guardarFecha" class="caja mb-5 flex flex-wrap items-end gap-3 p-4">
            <div><label class="etiqueta" for="nueva-entrega">Fecha de entrega (día/mes/año; vacío = sin fecha)</label>
                <input id="nueva-entrega" class="campo w-56" wire:model="entrega" placeholder="03/12/2026"></div>
            <button class="boton">Guardar fecha</button>
        </form>
    @endif

    @if ($faltan)
        <div class="aviso-alerta mb-5">
            <p class="font-semibold">No se puede liberar todavía: falta la matriz aprobada de {{ count($faltan) }} modelo(s).</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($faltan as $f)<li><span class="font-mono">{{ $f->clave }}</span> {{ $f->descripcion }} · <a class="enlace" href="{{ route('matrices', ['subir' => 1]) }}" wire:navigate>Subir matriz</a></li>@endforeach
            </ul>
        </div>
    @endif

    {{-- Números --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([['Muebles', $doc['muebles']], ['Piezas', number_format($doc['piezas'])], ['Horas de trabajo', CalculoMatriz::horas($doc['horas'])], ['Turnos', $doc['turnos']]] as [$t, $v])
            <div class="caja p-4"><p class="text-base text-texto-2">{{ $t }}</p><p class="cifras mt-1 text-3xl font-semibold">{{ $v }}</p></div>
        @endforeach
    </div>

    {{-- Botones --}}
    <div class="mt-5 flex flex-wrap gap-2.5">
        @if ($p->estado === 'NUEVO')
            <x-menu-descarga etiqueta="Descargar despiece (ingeniería)" icono="excel"
                :excel="route('pedidos.despiece', [$p, 'xlsx'])" :pdf="route('pedidos.despiece', [$p, 'pdf'])" textoPdf="PDF" />
            <button type="button" class="boton-rojo ml-auto" wire:click="liberar" @disabled($faltan)
                    wire:confirm="¿Liberar el pedido {{ $p->numero }} a producción? Se crea la orden de producción.">Liberar a producción</button>
        @else
            <x-menu-descarga etiqueta="Descargar orden de producción (planta)" icono="descargar" :rojo="true"
                :excel="route('pedidos.orden', [$p, 'xlsx'])" :pdf="route('pedidos.orden', [$p, 'pdf'])" />
            <x-menu-descarga etiqueta="Descargar despiece (ingeniería)" icono="excel"
                :excel="route('pedidos.despiece', [$p, 'xlsx'])" :pdf="route('pedidos.despiece', [$p, 'pdf'])" textoPdf="PDF" />
            @if ($p->estado === 'LIBERADO')
                <button type="button" class="boton ml-auto" wire:click="terminar" wire:confirm="¿Marcar el pedido {{ $p->numero }} como terminado?">Marcar terminado</button>
            @endif
        @endif
    </div>

    {{-- Pestañas --}}
    <div class="mt-6 flex gap-6 border-b border-borde" role="tablist">
        <button type="button" class="pestana" role="tab" aria-selected="{{ $pestana === 'partidas' ? 'true' : 'false' }}" wire:click="$set('pestana', 'partidas')">Partidas</button>
        <button type="button" class="pestana" role="tab" aria-selected="{{ $pestana === 'areas' ? 'true' : 'false' }}" wire:click="$set('pestana', 'areas')">Por área</button>
    </div>

    @if ($pestana === 'partidas')
        <div class="caja mt-4 overflow-hidden">
            <table class="tabla tabla-tarjetas">
                <thead><tr><th>Modelo</th><th>Cantidad</th><th>Piezas</th><th>Horas</th><th><span class="sr-only">Piezas</span></th></tr></thead>
                <tbody>
                @foreach ($doc['modelos'] as $i => $m)
                    <tr wire:key="modelo-{{ $i }}">
                        <td data-titulo="Modelo"><span><span class="block font-mono text-sm text-texto-2">{{ $m['clave'] }}</span><span class="block font-medium">{{ $m['modelo'] }}</span>
                            @if (! $m['matriz_id'])<span class="block text-sm font-medium text-ambar">Falta la matriz aprobada</span>@endif</span></td>
                        <td data-titulo="Cantidad" class="cifras">{{ $m['cantidad'] }}</td>
                        <td data-titulo="Piezas" class="cifras">{{ number_format($m['calculo']['piezas']) }}</td>
                        <td data-titulo="Horas" class="cifras">{{ CalculoMatriz::horas($m['calculo']['horas']) }}</td>
                        <td class="text-right">@if ($m['matriz_id'])<button type="button" class="boton" wire:click="abrir({{ $i }})">{{ $abierta === $i ? 'Ocultar piezas' : 'Ver piezas' }}</button>@endif</td>
                    </tr>
                    @if ($abierta === $i)
                        <tr><td colspan="5" class="bg-fondo p-0">
                            @include('livewire.matrices._piezas', ['datos' => $m['datos'], 'areas' => $areas, 'editable' => false, 'muebles' => $m['cantidad']])
                        </td></tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        @include('livewire.matrices._por-area', ['porArea' => $doc['por_area'], 'areas' => $areas, 'piezas' => $doc['piezas'], 'horas' => $doc['horas']])
    @endif
</div>
