@use('App\Livewire\Produccion\Explorador', 'E')
@php
    $buscando = trim($buscar) !== '';
    $origen = $fuente === 'DRIVE' ? 'Drive' : 'la carpeta';
    $destino = $this->actual?->ruta ?? 'la carpeta principal';
    $r = $this->resumen;
    $auto = $this->auto;
@endphp

<div x-data="{ arrastrando: false }"
     x-on:dragover.prevent="arrastrando = true"
     x-on:dragleave.self="arrastrando = false"
     x-on:drop.prevent="arrastrando = false; @if ($this->puedeEscribir) $wire.uploadMultiple('archivos', $event.dataTransfer.files) @endif">

    <x-titulo titulo="Planos" texto="Busca un plano y saca su despiece.">
        <button class="boton" wire:click="sincronizar" wire:loading.attr="disabled" wire:target="sincronizar"
                @disabled(in_array($this->sync['estado'] ?? null, ['EN_COLA', 'CORRIENDO'], true))>
            <x-icono nombre="sincronizar" class="size-5" /> Actualizar desde {{ $origen }}
        </button>
        @if ($this->puedeEscribir)
            <label class="boton cursor-pointer">
                <x-icono nombre="subir" class="size-5" /> Subir PDFs
                <input type="file" class="hidden" accept="application/pdf,.pdf" multiple wire:model="archivos">
            </label>
        @else
            <a class="boton" href="{{ route('google.conectar') }}"><x-icono nombre="drive" class="size-5" /> Conectar Google para subir PDFs</a>
        @endif
    </x-titulo>

    {{-- Avisos --}}
    <x-estado-sync :estado="$this->sync" class="mb-4" />
    @if ($mensaje)<div class="aviso-ok mb-4">{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif
    @error('archivos')<div class="aviso-error mb-4">{{ $message }}</div>@enderror
    @error('archivos.*')<div class="aviso-error mb-4">{{ $message }}</div>@enderror

    {{-- Buscador grande + filtros --}}
    <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-72 flex-1">
            <label class="sr-only" for="buscar-plano">Buscar plano</label>
            <input id="buscar-plano" type="search" class="campo h-13 text-lg" placeholder="Busca por clave o nombre…" wire:model.live.debounce.300ms="buscar">
        </div>
        <div>
            <label class="etiqueta" for="filtro-carpeta">Carpeta</label>
            <select id="filtro-carpeta" class="campo w-64" wire:model.live="carpeta">
                <option value="">Todas las carpetas</option>
                @foreach ($this->carpetas as $c)<option value="{{ $c['id'] }}">{{ $c['ruta'] }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="etiqueta" for="filtro-despiece">Despiece</label>
            <select id="filtro-despiece" class="campo w-48" wire:model.live="filtro">
                <option value="">Todos ({{ number_format($r['planos']) }})</option>
                <option value="SIN">Sin despiece ({{ number_format($r['sin']) }})</option>
                <option value="BORRADOR">Por revisar ({{ number_format($r['revision']) }})</option>
                <option value="APROBADO">Aprobado ({{ number_format($r['aprobados']) }})</option>
            </select>
        </div>
    </div>

    {{-- PDFs listos para subir --}}
    <div wire:loading.flex wire:target="archivos" class="caja mt-4 items-center gap-3 p-4 text-base text-texto-2">Cargando archivos…</div>
    @if ($archivos)
        <div class="caja mt-4 p-4">
            <p class="text-base font-medium">{{ count($archivos) }} PDF(s) listos para subir a <b>{{ $destino }}</b></p>
            <ul class="mt-3 divide-y divide-borde rounded-lg border border-borde">
                @foreach ($archivos as $i => $a)
                    <li class="flex items-center gap-3 px-3 py-2" wire:key="sube-{{ $i }}">
                        <span class="min-w-0 flex-1 truncate">{{ $a->getClientOriginalName() }}</span>
                        <span class="cifras text-sm text-texto-2">{{ number_format($a->getSize() / 1048576, 1) }} MB</span>
                        <button class="boton" wire:click="quitarArchivo({{ $i }})">Quitar</button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3 flex justify-end gap-2">
                <button class="boton" wire:click="$set('archivos', [])">Cancelar</button>
                <button class="boton-rojo" wire:click="subir" wire:loading.attr="disabled" wire:target="subir">
                    <span wire:loading.remove wire:target="subir">Subir a {{ $fuente === 'DRIVE' ? 'Drive' : 'la carpeta' }}</span>
                    <span wire:loading wire:target="subir">Subiendo…</span>
                </button>
            </div>
        </div>
    @endif
    @if ($resultados)
        <div class="caja mt-4 p-4">
            <div class="flex items-center justify-between"><p class="font-medium">Resultado de la subida</p>
                <button class="boton" wire:click="$set('resultados', [])">Cerrar</button></div>
            <ul class="mt-2 space-y-1">
                @foreach ($resultados as $res)
                    <li @class(['text-verde' => $res['ok'], 'text-rojo' => ! $res['ok']])>{{ $res['ok'] ? '✓' : '✗' }} {{ $res['nombre'] }} — {{ $res['mensaje'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Tabla de planos --}}
    <div class="caja relative mt-5 overflow-hidden">
        <div x-show="arrastrando" x-cloak class="absolute inset-0 z-10 grid place-items-center rounded-caja border-2 border-dashed border-rojo bg-rojo-suave/95 text-rojo">
            <p class="font-semibold">Suelta los PDFs para subirlos a {{ $destino }}</p>
        </div>

        @if ($this->planos->isEmpty())
            <div class="px-6 py-14 text-center text-base text-texto-2">
                @if ($buscando)
                    Ningún plano coincide con «{{ $buscar }}».
                @elseif ($r['planos'] === 0)
                    Todavía no hay planos. Dale a «Actualizar desde {{ $origen }}» o sube tus PDFs.
                @else
                    No hay planos con estos filtros.
                @endif
            </div>
        @else
            <table class="tabla tabla-tarjetas">
                <thead><tr><th>Clave</th><th>Nombre</th><th>Carpeta</th><th>Revisión</th><th>Despiece</th><th><span class="sr-only">Ver</span></th></tr></thead>
                <tbody>
                @foreach ($this->planos->take($mostrar) as $p)
                    <tr wire:key="plano-{{ $p->id }}">
                        <td data-titulo="Clave" class="font-mono whitespace-nowrap">{{ $p->clave }}</td>
                        <td data-titulo="Nombre"><span class="line-clamp-2">{{ $p->nombre }}</span></td>
                        <td data-titulo="Carpeta" class="text-texto-2">{{ $p->carpeta ?: 'Principal' }}</td>
                        <td data-titulo="Revisión" class="font-mono">{{ $p->revision }}</td>
                        <td data-titulo="Despiece"><x-estado :valor="E::estadoDespiece($p)" /></td>
                        <td class="text-right"><a href="{{ route('produccion.plano', $p) }}" wire:navigate class="boton">Ver →</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-borde px-4 py-3 text-base text-texto-2">
            @php($pintados = min($this->planos->count(), $mostrar))
            <span>{{ number_format($pintados) }} {{ $pintados === 1 ? 'plano' : 'planos' }}{{ $this->hayMas() ? ' · hay más' : '' }}</span>
            @if ($this->hayMas())
                <button type="button" class="boton" wire:click="mostrarMas" wire:loading.attr="disabled" wire:target="mostrarMas">Mostrar 50 más</button>
            @endif
        </div>
    </div>

    {{-- Más opciones: despiece automático, carpetas nuevas y cuenta de Google --}}
    <details class="caja mt-5 p-4" @if ($auto['activo']) open wire:poll.10s @endif>
        <summary class="cursor-pointer text-base font-semibold">Más opciones</summary>

        <div class="mt-4 flex flex-wrap items-center gap-4 border-b border-borde pb-4">
            <div class="min-w-0 flex-1">
                <p class="font-semibold">Sacar todos los despieces · {{ $auto['activo'] ? 'Prendido' : 'Apagado' }}</p>
                <p class="text-base text-texto-2">
                    @if ($auto['activo'] && $auto['en_curso'])
                        Leyendo {{ $auto['en_curso']->plano?->clave }} · {{ $auto['en_curso']->progreso ?? 'trabajando…' }}
                    @elseif ($auto['aviso'])
                        {{ $auto['aviso'] }}
                    @else
                        Lee uno por uno los {{ number_format($auto['pendientes']) }} planos sin despiece, sin IA. Todo queda "Por revisar".
                    @endif
                </p>
                <label class="mt-2 flex items-center gap-2 text-base">
                    <input type="checkbox" class="size-5 accent-rojo" @checked($auto['usa_ia']) wire:change="cambiarIaAuto($event.target.checked)">
                    Si un plano no trae tablas, leerlo con IA (Groq)
                </label>
            </div>
            @if ($auto['activo'])
                <button class="boton" wire:click="pausarAuto">Pausar</button>
            @else
                <button class="boton" wire:click="prenderAuto" @disabled($auto['pendientes'] === 0)
                        wire:confirm="Se va a sacar el despiece de {{ number_format($auto['pendientes']) }} planos, uno por uno. Todo queda por revisar. ¿Empezar?">Sacar todos los despieces</button>
            @endif
        </div>

        @if ($this->puedeEscribir)
            @if ($creandoCarpeta)
                <form wire:submit="crearCarpeta" class="mt-4 flex flex-wrap items-end gap-3">
                    <div class="min-w-64 flex-1">
                        <label class="etiqueta" for="nombre-carpeta">Nombre de la carpeta nueva, dentro de {{ $destino }}</label>
                        <input id="nombre-carpeta" class="campo" placeholder="Ej. VENTO, KFC 2026" wire:model="nombreCarpeta">
                        @error('nombreCarpeta')<p class="mt-1 text-base text-rojo">{{ $message }}</p>@enderror
                    </div>
                    <button type="button" class="boton" wire:click="$set('creandoCarpeta', false)">Cancelar</button>
                    <button class="boton" wire:loading.attr="disabled" wire:target="crearCarpeta">Crear en Drive</button>
                </form>
            @else
                <button class="boton mt-4" wire:click="$set('creandoCarpeta', true)"><x-icono nombre="carpeta-nueva" class="size-5" /> Nueva carpeta en Drive</button>
            @endif
        @endif

        @if ($fuente === 'DRIVE' && config('sula.planos.drive_escribir_con') === 'cuenta_conectada' && $this->conexion)
            <div class="mt-4 flex flex-wrap items-center gap-3 text-base">
                <span class="min-w-0 flex-1">Se sube a Drive como <b>{{ $this->conexion->email }}</b>.</span>
                <form method="POST" action="{{ route('google.desconectar') }}" onsubmit="return confirm('¿Desconectar la cuenta de Google?')">
                    @csrf
                    <button class="boton">Desconectar Google</button>
                </form>
            </div>
        @endif
        <p class="mt-4 text-base text-texto-2">Desde aquí no se borra, renombra ni mueve nada en Drive.</p>
    </details>
</div>
