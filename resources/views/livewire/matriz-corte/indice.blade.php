{{-- Matriz corte · índice (docs/diseno-as500/matriz-corte.png) --}}
<div wire:poll.60s>
    <x-titulo titulo="Matriz corte" texto="Matrices por proyecto: qué cortar, en qué área y cuántas horas lleva." :atras="false">
        <a href="{{ route('procesos') }}" wire:navigate class="boton-redondo size-13" title="Tiempos de proceso"><x-icono nombre="reloj" class="size-5" /></a>
        <button type="button" wire:click="abrirNueva" class="boton-rojo h-13 px-6 text-[15px]"><x-icono nombre="mas" class="size-5" /> Nueva matriz</button>
    </x-titulo>

    {{-- 4 tarjetas grandes (#[Lazy]: llegan después de la página) --}}
    <livewire:matriz-corte.tarjetas />

    {{-- Filtros --}}
    <x-filtros :activos="$activos" class="mt-7">
        <label class="pildora flex min-w-64 items-center gap-2">
            <x-icono nombre="buscar" class="size-4 text-tenue" />
            <input type="search" wire:model.live.debounce.300ms="buscar" placeholder="Folio, proyecto, nombre o pedido" class="w-full bg-transparent outline-none" aria-label="Buscar">
        </label>
        <select wire:model.live="cliente" class="pildora min-w-44 pr-8" aria-label="Cliente">
            <option value="">Todos los clientes</option>
            @foreach ($clientes as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
        </select>
        <select wire:model.live="estado" class="pildora min-w-44 pr-8" aria-label="Estado">
            <option value="">Todos los estados</option>
            @foreach ($estados as $v => $t)<option value="{{ $v }}">{{ $t }}</option>@endforeach
        </select>
        <input type="month" wire:model.live="mes" class="pildora" aria-label="Mes de entrega">
        @if ($activos)
            <button type="button" wire:click="limpiarFiltros" class="text-[13px] font-medium text-tenue hover:text-sula">Quitar filtros</button>
        @endif
    </x-filtros>

    @include('livewire.matriz-corte._panel', [
        'titulo' => 'Matrices de corte',
        'pestana' => $pestana,
        'pestanas' => collect(\App\Livewire\MatrizCorte\Indice::PESTANAS)->map(fn ($t, $k) => [$t, $matrices['conteos'][$k] ?? null])->all(),
        'vacio' => $matrices['total'] ? 'No hay matrices con estos filtros.' : 'Todavía no hay matrices. Crea la primera con "Nueva matriz".',
    ])

    {{-- Ventana: Nueva matriz --}}
    @if ($nueva)
        <div class="fixed inset-0 z-50 grid place-items-center bg-tinta/50 p-4" wire:keydown.escape.window="cerrarNueva">
            <form wire:submit="crear" class="hoja flex max-h-[92vh] w-full max-w-4xl flex-col p-7 shadow-flota">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-[22px] font-semibold tracking-tight">Nueva matriz de corte</h2>
                        <p class="text-[13.5px] text-tenue">
                            {{ $modo === 'drive' ? 'Elige los planos del catálogo de Drive (puedes mezclar claves de distintos proyectos), tengan o no despiece, y cuántos muebles de cada uno.' : 'Se crea en borrador con todos los modelos del proyecto que tengan despiece aprobado, en cantidad 0.' }}
                        </p>
                    </div>
                    <button type="button" wire:click="cerrarNueva" class="boton-redondo size-10 shrink-0" title="Cerrar"><x-icono nombre="cerrar" class="size-4" /></button>
                </div>

                @if ($error)<div class="aviso-error mb-3 flex items-center gap-2"><x-icono nombre="alerta" class="size-4" />{{ $error }}</div>@endif
                @if ($mensaje)<div class="aviso-ok mb-3 flex items-center gap-2"><x-icono nombre="ok" class="size-4" />{{ $mensaje }}</div>@endif

                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="block">
                        <span class="etiqueta">Nombre</span>
                        <input type="text" wire:model="nombre" class="campo mt-1 w-full uppercase" placeholder="CHEDRAUI GLOBAL" autofocus>
                    </label>
                    <label class="block">
                        <span class="etiqueta">Pedido u OT (opcional)</span>
                        <input type="text" wire:model="pedido" class="campo mt-1 w-full" placeholder="PED-0000">
                    </label>
                    <label class="block">
                        <span class="etiqueta">Entrega (opcional)</span>
                        <input type="date" wire:model="entrega" class="campo mt-1 w-full">
                    </label>
                </div>

                <div class="mt-4 flex flex-wrap items-center gap-2">
                    <div class="segmento" role="group" aria-label="Cómo elegir los modelos">
                        <button type="button" wire:click="$set('modo', 'drive')" aria-pressed="{{ $modo === 'drive' ? 'true' : 'false' }}"><x-icono nombre="drive" class="size-4" /> Catálogo de Drive</button>
                        <button type="button" wire:click="$set('modo', 'proyecto')" aria-pressed="{{ $modo === 'proyecto' ? 'true' : 'false' }}">Por proyecto</button>
                    </div>
                    @if ($modo === 'drive')
                        <button type="button" wire:click="actualizarDrive" class="boton ml-auto h-9 px-4 text-[13px]"
                                @disabled(in_array($sync['estado'] ?? null, ['EN_COLA', 'CORRIENDO'], true))
                                title="Corre sula:planos en el proceso de fondo: trae de Drive lo nuevo o cambiado">
                            <x-icono nombre="sincronizar" class="size-4" /> Actualizar desde Drive
                        </button>
                    @endif
                </div>

                <div class="mt-3 min-h-0 flex-1 overflow-y-auto">
                @if ($modo === 'drive' && $catalogo)
                    <x-estado-sync :estado="$sync" class="mb-3" />

                    {{-- Buscador: filtra carpetas y claves a la vez --}}
                    <div class="relative">
                        <x-icono nombre="buscar" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-tenue" />
                        <input type="search" class="campo w-full" style="padding-left: 2.25rem;" wire:model.live.debounce.300ms="buscarDrive"
                               placeholder="Carpeta, clave o nombre: chedraui, 0071, vitrina…">
                    </div>

                    {{-- Ruta --}}
                    @if (trim($buscarDrive) === '')
                        <nav class="mt-3 flex flex-wrap items-center gap-0.5 text-[13px]" aria-label="Ruta">
                            <button type="button" wire:click="abrirCarpeta(null)" @class(['flex items-center gap-1.5 rounded-md px-2 py-1 hover:bg-panel-alto', 'font-semibold' => ! $carpetaDrive, 'text-tenue' => $carpetaDrive])>
                                <x-icono nombre="drive" class="size-4" /> PLANOS
                            </button>
                            @foreach ($catalogo['camino'] as $paso)
                                <x-icono nombre="flecha" class="size-3.5 text-tenue/60" />
                                <button type="button" wire:click="abrirCarpeta({{ $paso['id'] }})" @class(['rounded-md px-2 py-1 hover:bg-panel-alto', 'font-semibold' => $loop->last, 'text-tenue' => ! $loop->last])>{{ $paso['nombre'] }}</button>
                            @endforeach
                        </nav>
                    @else
                        <p class="mt-3 text-[12.5px] text-tenue">Buscando «{{ $buscarDrive }}» en todas las carpetas</p>
                    @endif

                    {{-- Carpetas --}}
                    @if ($catalogo['carpetas'])
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($catalogo['carpetas'] as $c)
                                <button type="button" wire:click="abrirCarpeta({{ $c['id'] }})" wire:key="cd-{{ $c['id'] }}"
                                        class="flex items-center gap-3 rounded-2xl border border-borde bg-white px-3 py-2.5 text-left transition hover:border-borde-2">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-sula-suave text-sula"><x-icono nombre="carpeta" class="size-5" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-[13.5px] font-medium">{{ trim($buscarDrive) !== '' ? $c['ruta'] : $c['nombre'] }}</span>
                                        <span class="block text-[12px] text-tenue">
                                            {{ number_format($c['planos']) }} planos ·
                                            <span @class(['font-semibold', 'text-ok' => $c['aprobados'], 'text-tenue' => ! $c['aprobados']])>{{ number_format($c['aprobados']) }} con despiece</span>
                                            @if ($c['hijas']) · {{ $c['hijas'] }} carpetas @endif
                                        </span>
                                    </span>
                                    <x-icono nombre="flecha" class="size-4 text-tenue/50" />
                                </button>
                            @endforeach
                        </div>
                    @endif

                    {{-- Planos de la carpeta (o de la búsqueda) --}}
                    @if ($catalogo['planos'])
                        <div class="mt-3 flex items-center justify-between text-[12.5px]">
                            <span class="text-tenue">{{ count($catalogo['planos']) }}{{ $catalogo['hay_mas'] ? '+' : '' }} planos {{ trim($buscarDrive) !== '' ? 'encontrados' : 'en esta carpeta' }}</span>
                            <button type="button" wire:click="seleccionarTodos" class="font-medium text-sula hover:underline">
                                {{ collect($catalogo['planos'])->every(fn ($x) => array_key_exists($x['id'], $elegidos)) ? 'Quitar todos' : 'Seleccionar todos' }}
                            </button>
                        </div>
                        <div class="mt-3 overflow-hidden rounded-2xl border border-borde">
                            <table class="w-full text-left text-[13px]">
                                <thead class="tabla-cabecera">
                                    <tr>
                                        <th class="w-10 px-3 py-2">
                                            @php($todos = collect($catalogo['planos'])->every(fn ($x) => array_key_exists($x['id'], $elegidos)))
                                            <input type="checkbox" class="size-4 accent-sula" @checked($todos) wire:click="seleccionarTodos"
                                                   title="{{ $todos ? 'Quitar todos' : 'Seleccionar todos' }}" aria-label="Seleccionar todos los planos de la lista">
                                        </th>
                                        <th class="px-3 py-2">Clave</th>
                                        <th class="px-3 py-2">Plano</th>
                                        <th class="px-3 py-2">Despiece</th>
                                        <th class="w-28 px-3 py-2 text-right">Muebles</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-borde-2">
                                    @foreach ($catalogo['planos'] as $p)
                                        @php($esta = array_key_exists($p['id'], $elegidos))
                                        <tr wire:key="pd-{{ $p['id'] }}" @class(['bg-sula-suave/40' => $esta])>
                                            <td class="px-3 py-1.5">
                                                <input type="checkbox" class="size-4 accent-sula" @checked($esta)
                                                       wire:click="alternar({{ $p['id'] }})" aria-label="Elegir {{ $p['clave'] }}">
                                            </td>
                                            <td class="px-3 py-1.5 font-mono font-semibold whitespace-nowrap">{{ $p['clave'] }} <span class="font-normal text-tenue">{{ $p['revision'] }}</span></td>
                                            <td class="max-w-72 truncate px-3 py-1.5">{{ $p['nombre'] }}@if (trim($buscarDrive) !== '')<span class="block truncate text-[11.5px] text-tenue">{{ $p['carpeta'] }}</span>@endif</td>
                                            <td class="px-3 py-1.5 whitespace-nowrap">
                                                <x-chip-estado-despiece :estado="$p['estado']" />
                                                @if ($p['version'])<span class="ml-1 text-[11.5px] text-tenue">v{{ $p['version'] }}</span>@endif
                                            </td>
                                            <td class="px-3 py-1 text-right">
                                                @if ($esta)
                                                    <input type="number" min="0" step="1" class="campo h-8 w-20 text-right" wire:model.blur="elegidos.{{ $p['id'] }}" aria-label="Muebles de {{ $p['clave'] }}">
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @if ($catalogo['hay_mas'])
                                <div class="border-t border-borde px-3 py-2 text-center">
                                    <button type="button" wire:click="masPlanos" class="boton h-8 px-3 text-xs">Mostrar 50 más</button>
                                </div>
                            @endif
                        </div>
                    @elseif (! $catalogo['carpetas'])
                        <p class="py-10 text-center text-[13px] text-tenue">
                            {{ trim($buscarDrive) !== '' ? 'Ninguna carpeta ni plano coincide con «'.$buscarDrive.'».' : 'Esta carpeta está vacía. Si acabas de subir planos a Drive, dale «Actualizar desde Drive».' }}
                        </p>
                    @endif
                @elseif ($modo === 'proyecto')
                    <label class="block">
                        <span class="etiqueta">Proyecto (inicio de las claves)</span>
                        <input type="text" wire:model.live.debounce.300ms="proyecto" class="campo mt-1 w-full font-mono sm:w-72" placeholder="2-1-0071">
                    </label>
                    <div class="mt-4">
                        <p class="etiqueta mb-2">Proyectos</p>
                        <div class="grid max-h-56 gap-1.5 overflow-y-auto sm:grid-cols-2">
                            @forelse ($proyectos as $p)
                                <button type="button" wire:click="elegirProyecto('{{ $p['proyecto'] }}')" wire:key="p-{{ $p['proyecto'] }}" @class([
                                    'flex items-center justify-between gap-3 rounded-2xl border px-4 py-2.5 text-left transition',
                                    'border-sula bg-sula-suave' => trim($proyecto) === $p['proyecto'],
                                    'border-borde bg-panel hover:border-borde-2' => trim($proyecto) !== $p['proyecto'],
                                ])>
                                    <span class="font-mono text-[14px] font-semibold">{{ $p['proyecto'] }}</span>
                                    <span class="text-[12.5px] text-tenue">{{ $p['planos'] }} planos · <span @class(['font-semibold', 'text-ok' => $p['aprobados'], 'text-tenue' => ! $p['aprobados']])>{{ $p['aprobados'] }} aprobados</span></span>
                                </button>
                            @empty
                                <p class="text-[13px] text-tenue">Ningún proyecto empieza con "{{ $proyecto }}".</p>
                            @endforelse
                        </div>
                    </div>

                    @if ($infoProyecto)
                        <div class="mt-4 rounded-tarjeta bg-panel p-4 text-[13px]">
                            <p class="font-semibold">{{ count($infoProyecto['aprobados']) }} modelo(s) entran a la matriz
                                @if ($infoProyecto['cliente'])<span class="font-normal text-tenue">· {{ $infoProyecto['cliente'] }}</span>@endif
                            </p>
                            <ul class="mt-2 max-h-32 space-y-0.5 overflow-y-auto">
                                @foreach ($infoProyecto['aprobados'] as $a)
                                    <li class="truncate"><span class="font-mono text-sula">{{ $a['clave'] }}</span> {{ $a['descripcion'] }}</li>
                                @endforeach
                            </ul>
                            @if ($infoProyecto['faltan'])
                                <p class="mt-3 text-tenue">Sin despiece aprobado (no entran): {{ collect($infoProyecto['faltan'])->pluck('clave')->implode(', ') }}</p>
                            @endif
                        </div>
                    @endif
                @endif
                </div>

                {{-- Elegidos (de cualquier carpeta) --}}
                @if ($modo === 'drive' && $elegidosInfo->isNotEmpty())
                    <div class="mt-3 rounded-2xl bg-panel px-4 py-3 text-[13px]">
                        <div class="flex items-center justify-between gap-3">
                            <p class="font-semibold">{{ $elegidosInfo->count() }} plano(s) elegidos · {{ number_format(collect($elegidos)->sum(fn ($n) => (int) $n)) }} muebles</p>
                            <button type="button" wire:click="quitarTodos" class="text-[12.5px] font-medium text-tenue hover:text-sula">Quitar todos</button>
                        </div>
                        <div class="mt-2 flex max-h-20 flex-wrap gap-1.5 overflow-y-auto">
                            @foreach ($elegidosInfo as $e)
                                <span wire:key="el-{{ $e->id }}" class="inline-flex items-center gap-1.5 rounded-full border border-borde bg-white py-1 pr-1.5 pl-3">
                                    <span class="font-mono font-semibold">{{ $e->clave }}</span>
                                    <span class="text-tenue">×{{ $elegidos[$e->id] ?? 0 }}</span>
                                    <button type="button" wire:click="alternar({{ $e->id }})" class="grid size-5 place-items-center rounded-full text-tenue hover:bg-sula-suave hover:text-sula" aria-label="Quitar {{ $e->clave }}"><x-icono nombre="cerrar" class="size-3" /></button>
                                </span>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                    @if ($modo === 'drive')
                        <span class="mr-auto text-[12px] text-tenue">«Generar con IA» lee en el fondo los que no tienen despiece (sin IA primero) y propone los procesos.</span>
                    @endif
                    <button type="button" wire:click="cerrarNueva" class="boton h-11 px-5">Cancelar</button>
                    <button type="submit" @class(['h-11 px-6', 'boton' => $modo === 'drive', 'boton-rojo' => $modo !== 'drive'])
                            wire:loading.attr="disabled" @disabled($modo === 'drive' && ! $elegidos)><x-icono nombre="mas" class="size-4" /> Crear borrador</button>
                    @if ($modo === 'drive')
                        <button type="button" wire:click="generarConIa" class="boton-rojo h-11 px-6" wire:loading.attr="disabled" wire:target="generarConIa,crear"
                                @disabled(! $elegidos)>
                            <x-icono nombre="ia" class="size-4" />
                            <span wire:loading.remove wire:target="generarConIa">Generar con IA</span>
                            <span wire:loading wire:target="generarConIa">Creando…</span>
                        </button>
                    @endif
                </div>
            </form>
        </div>
    @endif
</div>
