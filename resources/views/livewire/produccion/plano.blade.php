@use('App\Support\Formato', 'F')

@php
    $estado = $d?->estado;
    $aprobado = $this->versiones->firstWhere('estado', 'APROBADO');
    // Avance del plano: cada paso es [nombre, detalle, hecho, actual]
    $pasos = [
        ['Plano', $plano->revision.' · '.($plano->origen === 'DRIVE' ? 'en Drive' : 'carpeta local'), true, false],
        ['Lectura', match ($estado) {
            null => 'Pendiente', 'LEYENDO' => $d->progreso ?? 'Trabajando…', 'ERROR' => 'Falló: intenta otra vez',
            default => match ($d->origen) {
                'IA' => 'Leído con IA'.($d->con_dibujos ? ' y dibujos' : ''),
                'LECTOR' => 'Leído del plano, sin IA',
                'COPIA' => isset($d->datos['copiado_de']) ? 'Copiado de '.$d->datos['copiado_de'] : 'Copia de otra versión',
                default => 'Captura manual',
            } },
            $estado !== null && ! in_array($estado, ['LEYENDO', 'ERROR'], true), in_array($estado, [null, 'LEYENDO', 'ERROR'], true)],
        ['Revisión', $conteo['errores'] ? $conteo['errores'].' pieza(s) por revisar' : ($estado === 'BORRADOR' ? 'Lista para aprobar' : ($aprobado ? 'Revisado' : 'Pendiente')),
            (bool) $aprobado, $estado === 'BORRADOR'],
        ['Aprobado', $aprobado ? 'v'.$aprobado->version.($aprobado->aprobado_por ? ' · '.$aprobado->aprobado_por : '') : 'Pendiente', (bool) $aprobado, false],
    ];
@endphp

<div>
<section class="mx-auto max-w-[100rem]">
    {{-- Ruta de regreso: PLANOS › VENTO › VITRINAS › clave --}}
    <nav class="mb-4 flex flex-wrap items-center gap-1 text-sm text-tenue" aria-label="Ruta">
        <a href="{{ route('produccion') }}" wire:navigate class="flex items-center gap-1.5 rounded-md px-1.5 py-0.5 hover:bg-panel hover:text-texto">
            <x-icono nombre="atras" class="size-4" /> Planos
        </a>
        @foreach ($plano->carpetaPadre?->camino() ?? [] as $paso)
            <x-icono nombre="flecha" class="size-3.5 text-tenue/60" />
            <a href="{{ route('produccion', ['carpeta' => $paso->id]) }}" wire:navigate class="rounded-md px-1.5 py-0.5 hover:bg-panel hover:text-texto">{{ $paso->nombre }}</a>
        @endforeach
        <x-icono nombre="flecha" class="size-3.5 text-tenue/60" />
        <span class="px-1.5 font-medium text-texto">{{ $plano->clave }}</span>
    </nav>

    <x-encabezado area="Producción · plano" :titulo="$plano->clave"
        :descripcion="$plano->nombre.($plano->activo ? '' : ' · ya no está en '.$plano->origen)">
        <x-slot:acciones>
            <x-estado :valor="\App\Livewire\Produccion\Explorador::estadoDespiece($plano)" />
            @if ($corrigiendo)
                <button class="boton" wire:click="$set('corrigiendo', false)"><x-icono nombre="atras" class="size-4" /> Volver al plano</button>
            @endif
        </x-slot:acciones>
        <x-slot:ayuda>
            <li>El plano se ve grande a la izquierda: usa el zoom del visor, o <b>Abrir en pestaña</b> para verlo a pantalla completa.</li>
            <li><b>Despiece</b>: la primera vez el sistema lee el plano (segundos o unos minutos) y al terminar se abre el PDF solo. Las siguientes veces abre directo.</li>
            <li>Si en el PDF algo sale marcado <span class="text-peligro">REVISAR</span>, dale <b>Corregir piezas</b>, arréglalo y vuelve a abrir el despiece.</li>
        </x-slot:ayuda>
    </x-encabezado>

    @if ($mensaje)<div class="aviso-ok mb-4 flex items-center gap-2"><x-icono nombre="ok" class="size-4" />{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4 flex items-center gap-2"><x-icono nombre="alerta" class="size-4" />{{ $error }}</div>@endif

    {{-- La IA está trabajando: se pregunta el avance cada 3 s y, al terminar, se abre el PDF.
         Si está atorada (proceso de fondo apagado o caído) se avisa en rojo y se puede cancelar. --}}
    @if ($estado === 'LEYENDO' && $this->atorado)
        <div class="aviso-error mb-4 flex flex-wrap items-center gap-3" wire:poll.5s="refrescar">
            <x-icono nombre="alerta" class="size-5 shrink-0" />
            <div class="min-w-0 flex-1">
                @if ($this->atorado === 'COLA')
                    <p class="font-semibold">El despiece está en la fila, pero el proceso de fondo está apagado</p>
                    <p class="mt-1">Nadie lo está procesando. Abre una terminal en la carpeta del sistema y corre
                        <code class="rounded bg-white/70 px-1 font-mono">./iniciar.sh</code>
                        (o <code class="rounded bg-white/70 px-1 font-mono">php artisan queue:work --timeout=1800 --tries=1</code>).
                        En cuanto lo prendas, arranca solo.</p>
                @else
                    <p class="font-semibold">La lectura se detuvo a medias</p>
                    <p class="mt-1">Lleva más de 5 minutos sin avanzar ({{ $d->progreso ?? 'sin avance' }}). Revisa la terminal del proceso de fondo; si se cerró, cancela e intenta otra vez.</p>
                @endif
            </div>
            <button class="boton" wire:click="cancelarLectura">Cancelar</button>
        </div>
    @elseif ($estado === 'LEYENDO')
        <div class="mb-4 overflow-hidden rounded-xl border border-info/25 bg-info/5" wire:poll.3s="refrescar">
            <div class="flex flex-wrap items-center gap-3 px-4 py-3">
                <span class="grid size-9 place-items-center rounded-lg bg-info/10 text-info"><x-icono nombre="ia" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold">Generando el despiece con IA…</p>
                    <p class="text-xs text-tenue">{{ $d->progreso ?? 'Trabajando…' }} · Puedes seguir viendo el plano; el PDF se abre solo al terminar.</p>
                </div>
            </div>
            <div class="h-1 w-full overflow-hidden bg-info/10"><div class="h-full w-1/3 animate-[pulse_1.5s_ease-in-out_infinite] rounded-full bg-info"></div></div>
        </div>
    @elseif ($estado === 'ERROR')
        <div class="aviso-error mb-4 flex flex-wrap items-center gap-3">
            <x-icono nombre="alerta" class="size-5 shrink-0" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">No se pudo generar el despiece</p>
                <p class="mt-1">{{ $d->error }}</p>
            </div>
            <button class="boton" wire:click="volverAGenerar">Intentar otra vez</button>
        </div>
    @endif

    @unless ($corrigiendo)
        <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
            {{-- Visor GRANDE del plano: el navegador trae su propio visor (zoom, páginas, imprimir).
                 #view=FitH = que la hoja ocupe todo el ancho. --}}
            <div class="tarjeta overflow-hidden">
                <div class="flex items-center gap-2 border-b border-borde px-4 py-2 text-xs text-tenue">
                    <x-icono nombre="pdf" class="size-4 text-peligro" />
                    <span class="min-w-0 flex-1 truncate">{{ $plano->nombre }}</span>
                    <a class="rounded-md px-2 py-1 font-medium hover:bg-panel-alto hover:text-texto" href="{{ route('produccion.pdf', $plano) }}" target="_blank" rel="noopener">
                        <span class="inline-flex items-center gap-1"><x-icono nombre="ojo" class="size-3.5" /> Abrir en pestaña</span>
                    </a>
                    <a class="rounded-md px-2 py-1 font-medium hover:bg-panel-alto hover:text-texto" href="{{ route('produccion.pdf', $plano) }}?descargar=1">
                        <span class="inline-flex items-center gap-1"><x-icono nombre="descargar" class="size-3.5" /> Descargar</span>
                    </a>
                </div>
                <div wire:ignore>
                    <iframe src="{{ route('produccion.pdf', $plano) }}#view=FitH" class="block h-[calc(100vh-17rem)] min-h-[32rem] w-full bg-panel-alto"
                            title="Plano {{ $plano->clave }}"></iframe>
                </div>
            </div>

            {{-- Panel lateral: acción principal, avance y ficha --}}
            <aside class="space-y-4 xl:sticky xl:top-20 xl:self-start">
                <div class="tarjeta p-4">
                    <p class="text-[13px] font-semibold">Despiece de producción</p>
                    <p class="mt-1 text-sm text-tenue">
                        @if ($this->despieceListo)
                            {{ $conteo['subensambles'] }} subensambles · {{ $conteo['piezas'] }} piezas
                            @if ($conteo['errores'])<span class="text-peligro"> · {{ $conteo['errores'] }} por revisar</span>@endif
                        @elseif ($estado === 'LEYENDO')
                            La IA está leyendo el plano.
                        @else
                            Se lee del plano sin IA (tablas de partes y cuadro de datos). Si no trae tablas, lo lee la IA.
                        @endif
                    </p>
                    <button class="boton-primario mt-3 w-full py-2.5" wire:click="pedirDespiece" wire:loading.attr="disabled" wire:target="pedirDespiece"
                            @disabled($estado === 'LEYENDO')>
                        <x-icono :nombre="$this->despieceListo ? 'pdf' : 'ia'" class="size-4" />
                        {{ $estado === 'LEYENDO' ? 'Generando despiece…' : ($this->despieceListo ? 'Ver despiece en PDF' : 'Sacar despiece') }}
                    </button>
                    @if ($d && $estado !== 'LEYENDO')
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <button class="boton text-xs" wire:click="corregir"><x-icono nombre="lista" class="size-4" /> Corregir piezas</button>
                            <button class="boton text-xs" wire:click="leerSinIa" wire:confirm="Se leerán otra vez las tablas del plano (sin IA) en una versión nueva. ¿Seguir?"><x-icono nombre="sincronizar" class="size-4" /> Leer sin IA</button>
                        </div>
                        <button class="boton mt-2 w-full" wire:click="volverAGenerar"
                                wire:confirm="Se leerá el plano con IA (usa cupo de Groq) en una versión nueva. ¿Seguir?">
                            <x-icono nombre="ia" class="size-5" /> Volver a leer con IA
                        </button>
                    @endif
                </div>

                {{-- v0.7: la matriz de corte de ingeniería de este modelo --}}
                @if ($hayMatriz)
                    <div class="tarjeta p-4">
                        <p class="text-base font-semibold">Matriz de corte de este modelo</p>
                        <ul class="mt-2 space-y-1.5 text-base">
                            @forelse ($matrices as $mm)
                                <li class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('matrices.detalle', $mm) }}" wire:navigate class="enlace">Versión {{ $mm->version }}</a>
                                    <x-estado :valor="$mm->estado" />
                                </li>
                            @empty
                                <li class="text-texto-2">Todavía no hay matriz para {{ $plano->clave }}.</li>
                            @endforelse
                        </ul>
                        <a href="{{ route('matrices', ['subir' => 1]) }}" wire:navigate class="boton mt-3 w-full"><x-icono nombre="subir" class="size-5" /> Subir matriz</a>
                    </div>
                @endif

                {{-- Avance --}}
                <div class="tarjeta p-4">
                    <p class="mb-3 text-[13px] font-semibold">Avance</p>
                    <ol class="space-y-0">
                        @foreach ($pasos as $k => [$nombre, $detalle, $hecho, $actual])
                            <li class="relative flex gap-3 pb-4 last:pb-0">
                                @unless ($loop->last)
                                    <span @class(['absolute top-7 bottom-0 left-[13px] w-0.5', 'bg-ok/40' => $hecho, 'bg-borde' => ! $hecho])></span>
                                @endunless
                                <span @class([
                                    'relative grid size-7 shrink-0 place-items-center rounded-full text-xs font-semibold',
                                    'bg-ok text-white' => $hecho,
                                    'bg-sula-suave text-sula ring-2 ring-sula/30' => ! $hecho && $actual,
                                    'bg-panel-alto text-tenue' => ! $hecho && ! $actual,
                                ])>
                                    @if ($hecho)<x-icono nombre="ok" class="size-4" />@else{{ $k + 1 }}@endif
                                </span>
                                <span class="min-w-0 pt-0.5">
                                    <span @class(['block text-sm font-medium', 'text-tenue' => ! $hecho && ! $actual])>{{ $nombre }}</span>
                                    <span class="block truncate text-xs text-tenue">{{ $detalle }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                {{-- Ficha --}}
                <div class="tarjeta p-4">
                    <p class="mb-2 text-[13px] font-semibold">Ficha del plano</p>
                    <dl class="divide-y divide-borde text-sm">
                        @foreach (array_filter([
                            'Clave' => $plano->clave,
                            'Revisión' => $plano->revision,
                            'Carpeta' => $plano->carpeta ?: 'Raíz',
                            'Origen' => $plano->origen === 'DRIVE' ? 'Google Drive' : 'Carpeta local',
                            'Modificado' => $plano->modificado_en_origen ? F::fecha($plano->modificado_en_origen) : null,
                            'Tamaño' => $plano->tamano_bytes ? number_format($plano->tamano_bytes / 1048576, 1).' MB' : null,
                        ]) as $k => $v)
                            <div class="flex justify-between gap-3 py-1.5">
                                <dt class="text-tenue">{{ $k }}</dt>
                                <dd class="truncate text-right font-medium">{{ $v }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($this->versiones->isNotEmpty())
                        <p class="mt-4 mb-2 text-[13px] font-semibold">Versiones del despiece</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($this->versiones as $v)
                                <button wire:click="verVersion({{ $v->version }})" title="{{ $v->estado }}"
                                    @class(['chip py-1', 'border-sula text-sula' => $d?->id === $v->id, 'border-borde text-tenue hover:text-texto' => $d?->id !== $v->id])>
                                    v{{ $v->version }} · {{ strtolower($v->estado) }}
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>
            </aside>
        </div>
    @endunless

    {{-- Editor de piezas: escondido hasta que se pide "Corregir piezas" --}}
    @if ($corrigiendo && $d)
        <div class="space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                @if ($pdfDespiece)
                    <button class="boton" wire:click="$set('verDespiece', true)"><x-icono nombre="pdf" class="size-4" /> Ver PDF del despiece</button>
                @endif
                <p class="ml-2 text-sm font-medium">Versiones:</p>
                @foreach ($this->versiones as $v)
                    <button wire:click="verVersion({{ $v->version }})"
                        @class(['chip py-1', 'border-sula text-texto' => $d->id === $v->id, 'border-borde text-tenue hover:text-texto' => $d->id !== $v->id])>
                        v{{ $v->version }} · {{ $v->estado }}
                    </button>
                @endforeach
            </div>

                {{-- Datos que la IA leyó del cuadro del plano --}}
                @php($dp = $d->datos['plano'] ?? [])
                @if (array_filter($dp) || ! empty($d->datos['leyenda']))
                    <div class="grid gap-3 text-sm sm:grid-cols-2">
                        <div class="rounded-lg border border-borde bg-panel px-4 py-3">
                            @foreach (['descripcion' => 'Mueble', 'modelo' => 'Modelo', 'cliente' => 'Cliente', 'acabado' => 'Acabado'] as $k => $n)
                                @if (! empty($dp[$k]))<p><span class="etiqueta inline">{{ $n }}</span> {{ $dp[$k] }}</p>@endif
                            @endforeach
                        </div>
                        <div class="rounded-lg border border-borde bg-panel px-4 py-3 font-mono text-xs">
                            <p class="etiqueta">Leyenda de materiales</p>
                            @forelse ($d->datos['leyenda'] ?? [] as $codigo => $texto)
                                <p><span class="text-tenue">{{ $codigo }}</span> {{ $texto }}</p>
                            @empty
                                <p class="text-tenue">—</p>
                            @endforelse
                        </div>
                    </div>
                @endif

                {{-- Barra de acciones --}}
                <div class="flex flex-wrap items-center gap-2">
                    <x-chip-despiece :despiece="$d" />
                    <span class="font-mono text-xs text-tenue">
                        {{ $conteo['subensambles'] }} subensambles · {{ $conteo['piezas'] }} piezas
                        @if ($conteo['errores']) · <span class="text-peligro">{{ $conteo['errores'] }} en rojo</span> @endif
                        · {{ ['IA' => 'Leído con IA', 'LECTOR' => 'Leído sin IA', 'COPIA' => 'Copia', 'MANUAL' => 'Captura manual'][$d->origen] ?? $d->origen }}{{ $d->con_dibujos ? ' + dibujos' : '' }}
                        @if ($d->aprobado_en) · aprobado {{ F::fecha($d->aprobado_en) }} por {{ $d->aprobado_por }} @endif
                    </span>
                    <div class="ml-auto flex flex-wrap gap-2">
                        @if ($editable)
                            <button class="boton" wire:click="guardar">
                                <span wire:loading.remove wire:target="guardar">Guardar</span>
                                <span wire:loading wire:target="guardar">Guardando…</span>
                            </button>
                            <button class="boton-primario" wire:click="aprobar" wire:confirm="¿Aprobar este despiece? Ya no se podrá editar (sí se puede sacar una versión nueva).">Aprobar</button>
                        @elseif ($d->estado === 'APROBADO')
                            <button class="boton" wire:click="nuevaVersion">Nueva versión</button>
                        @elseif ($d->estado === 'REEMPLAZADO')
                            <button class="boton" wire:click="nuevaVersion">Copiar a versión nueva</button>
                        @endif
                        @if ($d->estado !== 'LEYENDO')
                            <button class="boton" wire:click="leerConIa" wire:confirm="Se leerá el plano otra vez y se hará una versión nueva. ¿Seguir?">Volver a generar</button>
                        @endif
                    </div>
                </div>
                @if ($d->estado !== 'LEYENDO')
                    <label class="flex items-center gap-2 text-xs text-tenue">
                        <input type="checkbox" class="accent-sula" wire:model="conDibujos"> Al volver a leer, revisar también los dibujos
                    </label>
                @endif

                @include('livewire.produccion._despiece')

                {{-- Explosión por mueble --}}
                @if ($this->explosion)
                    <div>
                        <p class="etiqueta">Explosión: total por mueble</p>
                        <div class="tarjeta overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="tabla-cabecera">
                                    <tr>
                                        <th class="px-4 py-2 text-left">Material</th>
                                        <th class="px-4 py-2 text-right">Piezas</th>
                                        <th class="px-4 py-2 text-right">Medida</th>
                                    </tr>
                                </thead>
                                <tbody class="cifras divide-y divide-borde font-mono text-xs">
                                    @foreach ($this->explosion as $f)
                                        <tr>
                                            <td class="px-4 py-2"><span class="font-semibold">{{ $f['material']->clave }}</span> <span class="font-sans text-tenue">{{ $f['material']->descripcion }}</span></td>
                                            <td class="px-4 py-2 text-right">{{ F::num($f['piezas']) }}</td>
                                            <td class="px-4 py-2 text-right">{{ $f['unidad'] ? F::num($f['medida']).' '.$f['unidad'] : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="mt-1 font-mono text-[11px] text-tenue">Medida neta (sin merma ni plan de corte): eso se decide en la cotización.</p>
                    </div>
                @endif
        </div>
    @endif

    {{-- Procesos por pieza (las "X" de la Matriz corte): se guardan en el despiece, así cada pedido ya sale marcado --}}
    @if ($procesosCatalogo && $procesosPiezas->isNotEmpty())
        <details class="tarjeta mt-4 p-0" @if ($corrigiendo) open @endif>
            <summary class="flex cursor-pointer flex-wrap items-center gap-3 px-5 py-4">
                <x-icono nombre="corte" class="size-4" />
                <span class="text-[14px] font-semibold">Procesos por pieza</span>
                <span class="text-[12.5px] text-tenue">Qué áreas recorre cada pieza (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón)</span>
                <button type="button" wire:click="proponerProcesos" class="boton ml-auto h-8 text-xs">Proponer a las que no tienen</button>
            </summary>
            <div class="overflow-x-auto border-t border-borde">
                <table class="w-full min-w-[820px] text-[13px]">
                    <thead class="tabla-cabecera">
                        <tr>
                            <th class="px-4 py-2 text-left">Pieza</th><th class="px-3 py-2 text-left">Material</th>
                            @foreach ($procesosCatalogo as $pc)<th class="px-2 py-2 text-center" style="color: {{ $pc['color'] === '#a1a1aa' ? '#6b6b66' : $pc['color'] }}">{{ $pc['nombre'] }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($procesosPiezas as $ps)
                            <tr class="bg-hoja/70"><td colspan="{{ 2 + count($procesosCatalogo) }}" class="px-4 py-1.5 text-[11.5px] font-medium tracking-wider text-tenue uppercase">{{ $ps->nombre }} · ×{{ rtrim(rtrim((string) $ps->cantidad, '0'), '.') }}</td></tr>
                            @foreach ($ps->piezas as $pz)
                                @php($marcados = $pz->procesos->pluck('proceso_id')->flip())
                                <tr class="border-t border-borde-2" wire:key="pp-{{ $pz->id }}">
                                    <td class="px-4 py-1.5">{{ $pz->descripcion }}</td>
                                    <td class="max-w-56 truncate px-3 py-1.5 text-tenue">{{ $pz->material_texto }}</td>
                                    @foreach ($procesosCatalogo as $clave => $pc)
                                        @php($si = isset($marcados[$pc['id']]))
                                        <td class="px-2 py-1 text-center">
                                            <input type="checkbox" @checked($si) wire:click="marcarProceso({{ $pz->id }}, '{{ $clave }}', {{ $si ? 'false' : 'true' }})"
                                                   class="size-4 cursor-pointer" style="accent-color: {{ $pc['color'] }}" aria-label="{{ $pc['nombre'] }} · {{ $pz->descripcion }}">
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
</section>

{{-- Ventana: PDF del despiece --}}
@if ($verDespiece && $pdfDespiece)
    <div class="fixed inset-0 z-30 bg-tinta/50" wire:click="$set('verDespiece', false)"></div>
    <div class="fixed inset-2 z-40 flex flex-col overflow-hidden rounded-xl border border-borde bg-panel shadow-flota sm:inset-6">
        <div class="flex flex-wrap items-center gap-2 border-b border-borde px-4 py-3">
            <x-icono nombre="pdf" class="size-5 text-peligro" />
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Despiece {{ $plano->clave }} <span class="font-normal text-tenue">· v{{ $d->version }}</span></p>
                @if ($conteo['errores'])
                    <p class="text-xs text-peligro">{{ $conteo['errores'] }} pieza(s) marcadas REVISAR: dale "Corregir piezas" para arreglarlas.</p>
                @endif
            </div>
            <a class="boton-primario" href="{{ $pdfDespiece }}&descargar=1"><x-icono nombre="descargar" class="size-4" /> Descargar PDF</a>
            <a class="boton" href="{{ $pdfDespiece }}" target="_blank" rel="noopener">Abrir en pestaña</a>
            <button class="boton" wire:click="corregir">Corregir piezas</button>
            <button class="boton" wire:click="volverAGenerar" wire:confirm="Se leerá el plano otra vez y se hará una versión nueva. ¿Seguir?">Volver a generar</button>
            <button class="rounded p-1.5 text-tenue hover:bg-panel-alto hover:text-texto" wire:click="$set('verDespiece', false)" aria-label="Cerrar">
                <x-icono nombre="cerrar" />
            </button>
        </div>
        {{-- Datos del pedido: al cambiarlos se vuelve a armar el PDF --}}
        <div class="flex flex-wrap items-end gap-3 border-b border-borde bg-panel-alto/60 px-4 py-2.5">
            <div>
                <label class="etiqueta" for="pdf-cantidad">Muebles a producir</label>
                <input id="pdf-cantidad" type="number" min="1" class="campo w-28 py-1.5 font-mono" wire:model.live.debounce.600ms="pdfCantidad">
            </div>
            <div>
                <label class="etiqueta" for="pdf-pedido">Pedido / OT</label>
                <input id="pdf-pedido" class="campo w-40 py-1.5 uppercase" placeholder="PED-3492" wire:model.live.debounce.600ms="pdfPedido">
            </div>
            <div>
                <label class="etiqueta" for="pdf-entrega">Fecha de entrega</label>
                <input id="pdf-entrega" type="date" class="campo w-44 py-1.5" wire:model.live="pdfEntrega">
            </div>
            <p class="pb-2 text-xs text-tenue">El PDF calcula cuánto producir de cada pieza, el material a pedir y arma una hoja por área.</p>
        </div>
        <iframe src="{{ $pdfDespiece }}#view=FitH" class="min-h-0 w-full flex-1 bg-panel-alto" title="Despiece {{ $plano->clave }}"></iframe>
    </div>
@endif

{{-- Ventana: cotizar --}}
@if ($cotizando)
    <button class="fixed inset-0 z-30 bg-tinta/50" aria-label="Cerrar" wire:click="$set('cotizando', false)"></button>
    <div class="fixed inset-x-4 top-24 z-40 mx-auto max-w-md rounded-xl border border-borde bg-panel p-6 shadow-flota">
        <p class="text-xs font-medium text-sula uppercase">Cotizar · {{ $plano->clave }}</p>
        <h2 class="mt-1 text-lg font-semibold">Nueva cotización con este despiece</h2>
        <p class="mt-2 text-sm text-tenue">Se crea en BORRADOR con las piezas ya multiplicadas por subensamble. Ahí ajustas merma, plan de corte y parámetros.</p>
        <div class="mt-4 space-y-3">
            <div>
                <label class="etiqueta" for="cot-cliente">Cliente</label>
                <select id="cot-cliente" class="campo" wire:model="clienteId">
                    <option value="">Sin cliente (parámetros de SULA)</option>
                    @foreach ($clientes as $cl)
                        <option value="{{ $cl->id }}">{{ $cl->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="etiqueta" for="cot-cantidad">Cantidad de muebles</label>
                <input id="cot-cantidad" type="number" min="1" class="campo w-32 font-mono" wire:model="cantidad">
            </div>
        </div>
        <div class="mt-5 flex justify-end gap-2">
            <button class="boton" wire:click="$set('cotizando', false)">Cancelar</button>
            <button class="boton-primario" wire:click="cotizar">Crear cotización</button>
        </div>
    </div>
@endif
</div>
