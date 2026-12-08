@php use App\Matriz\CalculoMatriz; @endphp
<div>
    <x-titulo titulo="Subir pedido" texto="Sube el PDF, revisa las partidas y libéralo a producción." :atras="route('pedidos')" />

    <x-guia-pasos class="mb-6" :pasos="['Sube el PDF', 'Revisa las partidas', 'Liberar a producción']" :actual="$paso === 1 ? 1 : (count($faltan) ? 2 : 3)" />

    @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif

    @if ($paso === 1)
        {{-- ① Sube el PDF --}}
        <div class="caja p-5">
            <label class="etiqueta" for="archivo-pedido">PDF del pedido</label>
            <input id="archivo-pedido" type="file" wire:model="archivo" accept="application/pdf" class="campo py-2.5">
            @error('archivo')<p class="mt-2 text-base text-rojo">{{ $message }}</p>@enderror
            <p class="mt-2 text-base text-texto-2" wire:loading wire:target="archivo">Leyendo el pedido…</p>
        </div>

        @if ($datos)
            <div class="caja mt-5 p-5">
                <h2 class="text-xl font-semibold">Esto es lo que se leyó</h2>
                <p class="mt-1 text-base text-texto-2">Corrige lo que haga falta antes de seguir.
                    @if (($datos['metodo'] ?? '') === 'ia')<strong class="text-ambar">Plantilla nueva leída con IA: revisa todo.</strong>@endif</p>
                @foreach ($datos['avisos'] ?? [] as $a)<p class="aviso-alerta mt-3">{{ $a }}</p>@endforeach

                <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="etiqueta" for="d-numero">Número de pedido</label><input id="d-numero" class="campo" wire:model="datos.numero"></div>
                    <div><label class="etiqueta" for="d-cliente">Cliente</label><input id="d-cliente" class="campo" wire:model="datos.cliente"></div>
                    <div><label class="etiqueta" for="d-ref">Referencia / sucursal</label><input id="d-ref" class="campo" wire:model="datos.referencia"></div>
                    <div><label class="etiqueta" for="d-entrega">Fecha de entrega (día/mes/año)</label><input id="d-entrega" class="campo" wire:model="datos.entrega" placeholder="03/12/2026"></div>
                </div>

                <h3 class="mt-6 mb-2 text-lg font-semibold">Partidas ({{ count($partidas) }})</h3>
                <div class="overflow-x-auto rounded-caja border border-borde">
                    <table class="tabla">
                        <thead><tr><th>Clave</th><th>Descripción</th><th class="w-28">Cantidad</th><th><span class="sr-only">Quitar</span></th></tr></thead>
                        <tbody>
                        @foreach ($partidas as $i => $p)
                            <tr wire:key="partida-{{ $i }}">
                                <td><input class="campo w-44 font-mono" wire:model="partidas.{{ $i }}.clave" aria-label="Clave"></td>
                                <td><input class="campo" wire:model="partidas.{{ $i }}.descripcion" aria-label="Descripción"></td>
                                <td><input type="number" min="1" class="campo" wire:model="partidas.{{ $i }}.cantidad" aria-label="Cantidad"></td>
                                <td><button type="button" class="boton" wire:click="quitarPartida({{ $i }})">Quitar</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex flex-wrap gap-2.5">
                    <button type="button" class="boton" wire:click="agregarPartida">Agregar partida</button>
                    <button type="button" class="boton-rojo ml-auto" wire:click="guardar" wire:loading.attr="disabled">Guardar y revisar partidas →</button>
                </div>
            </div>
        @endif
    @else
        {{-- ② Revisa las partidas · ③ Liberar --}}
        <div class="caja p-5">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="mr-auto text-xl font-semibold">Pedido {{ $pedido->numero }} · {{ $pedido->cliente ?: 'sin cliente' }}</h2>
                <button type="button" class="boton" wire:click="revisarDeNuevo">Volver a buscar matrices</button>
            </div>
            <p class="mt-1 text-base text-texto-2">Cada partida se fabrica con la matriz aprobada de su clave.</p>

            <div class="mt-4 overflow-x-auto rounded-caja border border-borde">
                <table class="tabla tabla-tarjetas">
                    <thead><tr><th>Clave</th><th>Descripción</th><th>Cantidad</th><th>Matriz</th></tr></thead>
                    <tbody>
                    @foreach ($pedido->partidas as $p)
                        <tr wire:key="pp-{{ $p->id }}" @class(['bg-ambar-suave' => ! $p->matriz])>
                            <td data-titulo="Clave" class="font-mono">{{ $p->clave }}</td>
                            <td data-titulo="Descripción">{{ $p->descripcion }}</td>
                            <td data-titulo="Cantidad" class="cifras">{{ $p->cantidad }}</td>
                            <td data-titulo="Matriz">
                                @if ($p->matriz)
                                    <span class="text-verde">✓ Aprobada · versión {{ $p->matriz->version }}</span>
                                    <span class="text-texto-2">· {{ CalculoMatriz::horas($p->matriz->calculo()['horas'] * $p->cantidad) }}</span>
                                @elseif (isset($porRevisar[$p->clave]))
                                    <span class="font-medium text-ambar">La matriz está por revisar ·</span>
                                    <a class="enlace" href="{{ route('matrices.detalle', $porRevisar[$p->clave]) }}" wire:navigate>Revisar y aprobar</a>
                                @else
                                    <span class="font-medium text-ambar">Falta la matriz de este modelo ·</span>
                                    <a class="enlace" href="{{ route('matrices', ['subir' => 1]) }}" wire:navigate>Subir matriz</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-5 flex flex-wrap items-center gap-3">
                @if ($faltan)
                    <p class="text-base text-ambar">No se puede liberar: faltan {{ count($faltan) }} matriz(es) aprobada(s). El pedido quedó guardado como Nuevo.</p>
                @endif
                <a href="{{ route('pedidos.detalle', $pedido) }}" wire:navigate class="boton ml-auto">Ver el pedido</a>
                <button type="button" class="boton-rojo" wire:click="liberar" @disabled($faltan)
                        wire:confirm="¿Liberar el pedido {{ $pedido->numero }} a producción? Se crea la orden de producción.">Liberar a producción</button>
            </div>
        </div>
    @endif
</div>
