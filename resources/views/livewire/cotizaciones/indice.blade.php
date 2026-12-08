@use('App\Support\Formato', 'F')

<div>
<section class="mx-auto max-w-7xl">
    <x-encabezado area="Ventas" titulo="Cotizaciones"
        descripcion="Una cotización por plano. Mientras está en borrador se calcula con los precios de hoy; al enviarla, los precios se congelan.">
        <x-slot:acciones>
            <button class="boton-primario" wire:click="nueva"><x-icono nombre="mas" class="size-4" /> Nueva cotización</button>
        </x-slot:acciones>
        <x-slot:ayuda>
            <li>La forma más rápida: en <b>Producción</b>, abre el plano, aprueba su despiece y dale <b>Cotizar este plano</b>.</li>
            <li>También puedes crearla aquí y pegar el despiece desde Excel.</li>
            <li><b>Enviar</b> congela los precios. Para cambiarla después se abre una nueva revisión (R1, R2…).</li>
        </x-slot:ayuda>
    </x-encabezado>

    @php($k = $this->kpis)
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="kpi">
            <p class="text-xs text-tenue">En borrador</p>
            <p class="cifras mt-2 text-3xl tracking-tight font-semibold">{{ $k['borradores'] }}</p>
        </div>
        <div class="kpi">
            <p class="text-xs text-tenue">Enviadas · {{ $k['n_enviadas'] }}</p>
            <p class="cifras mt-2 text-2xl tracking-tight font-semibold text-alerta">{{ F::dinero($k['enviadas']) }}</p>
        </div>
        <div class="kpi">
            <p class="text-xs text-tenue">Aprobadas · {{ $k['n_aprobadas'] }}</p>
            <p class="cifras mt-2 text-2xl tracking-tight font-semibold text-ok">{{ F::dinero($k['aprobadas']) }}</p>
        </div>
        <div class="kpi">
            <p class="text-xs text-tenue">Tasa de aprobación</p>
            <p class="cifras mt-2 text-3xl tracking-tight font-semibold">{{ $k['tasa'] === null ? '—' : $k['tasa'].'%' }}</p>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center gap-3">
        <div class="segmento" role="group" aria-label="Filtrar por estado">
            @foreach (['' => 'Todas', 'BORRADOR' => 'Borrador', 'ENVIADA' => 'Enviadas', 'APROBADA' => 'Aprobadas', 'RECHAZADA' => 'Rechazadas'] as $e => $nombre)
                <button wire:click="$set('estado', '{{ $e }}')" aria-pressed="{{ $estado === $e ? 'true' : 'false' }}">{{ $nombre }}</button>
            @endforeach
        </div>
        <div class="relative ml-auto w-full sm:w-72">
            <x-icono nombre="buscar" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-tenue" />
            <input class="campo" style="padding-left: 2.25rem;" placeholder="Folio, plano, mueble o cliente" wire:model.live.debounce.300ms="buscar">
        </div>
    </div>

    <div class="mt-4 tarjeta overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="tabla-cabecera">
                <tr>
                    <th class="px-4 py-3">Folio</th>
                    <th class="px-4 py-3">Plano</th>
                    <th class="px-4 py-3">Mueble</th>
                    <th class="px-4 py-3">Cliente</th>
                    <th class="px-4 py-3 text-right">Cant.</th>
                    <th class="px-4 py-3 text-right">Precio unitario</th>
                    <th class="px-4 py-3 text-right">Total pedido</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3">Riesgo</th>
                    <th class="px-4 py-3">Actualizada</th>
                </tr>
            </thead>
            <tbody class="cifras divide-y divide-borde">
                @forelse ($this->lista as $c)
                    <tr wire:key="cot-{{ $c->id }}" class="hover:bg-panel-alto/50">
                        <td class="px-4 py-3 font-mono font-semibold whitespace-nowrap">
                            <a href="{{ route('cotizaciones.editor', $c) }}" wire:navigate class="hover:text-sula">{{ $c->folio }}</a>
                            @if ($c->revision > 0)<span class="text-tenue"> R{{ $c->revision }}</span>@endif
                        </td>
                        <td class="px-4 py-3 font-mono text-xs whitespace-nowrap">{{ $c->plano_codigo }} <span class="text-tenue">{{ $c->plano_rev }}</span></td>
                        <td class="min-w-48 px-4 py-3">
                            <a href="{{ route('cotizaciones.editor', $c) }}" wire:navigate class="line-clamp-1 hover:text-sula">{{ $c->descripcion }}</a>
                        </td>
                        <td class="px-4 py-3 text-tenue">{{ $c->cliente?->nombre ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ $c->cantidad }}</td>
                        <td class="px-4 py-3 text-right font-mono">{{ F::dinero($c->precio_lista) }}</td>
                        <td class="px-4 py-3 text-right font-mono font-semibold">{{ F::dinero($c->total_lista) }}</td>
                        <td class="px-4 py-3"><x-chip-estado :estado="$c->estado" :vencida="$c->estaVencida()" /></td>
                        <td class="px-4 py-3">
                            @if ($c->riesgo_lista) <x-chip-riesgo :nivel="$c->riesgo_lista" />
                            @else <span class="text-xs text-tenue">congelada</span> @endif
                        </td>
                        <td class="px-4 py-3 text-xs whitespace-nowrap text-tenue">{{ F::fecha($c->actualizado_en) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="px-4 py-12 text-center text-tenue">Todavía no hay cotizaciones. Crea la primera con <b>Nueva cotización</b> o desde un plano aprobado.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@if ($creando)
    <button class="fixed inset-0 z-30 bg-tinta/50" aria-label="Cerrar" wire:click="$set('creando', false)"></button>
    <aside class="fixed inset-y-0 right-0 z-40 w-full max-w-xl overflow-y-auto border-l border-borde bg-panel px-6 py-6 shadow-flota">
        <p class="text-[13px] font-medium text-sula">Ventas</p>
        <h2 class="mt-1 mb-6 text-lg font-semibold">Nueva cotización</h2>
        @include('livewire.cotizaciones._encabezado', [
            'campo' => 'form', 'accion' => 'crear', 'textoBoton' => 'Crear y capturar despiece',
            'cancelar' => "\$set('creando', false)",
        ])
    </aside>
@endif
</div>
