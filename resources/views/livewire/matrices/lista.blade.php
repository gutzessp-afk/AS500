@php use App\Matriz\CalculoMatriz; @endphp
<div>
    <x-titulo titulo="Matrices de corte" texto="Sube la matriz que hizo ingeniería, revísala y apruébala.">
        <button type="button" class="boton-rojo" wire:click="$toggle('subir')"><x-icono nombre="subir" class="size-5" /> Subir matriz</button>
    </x-titulo>

    <x-guia-pasos class="caja mb-6 px-5 py-4" :pasos="['Sube la matriz de ingeniería', 'Revisa piezas y áreas', 'Aprueba']" />

    @if ($subir)
        <section class="caja mb-6 p-5">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="mr-auto text-xl font-semibold">Subir matriz</h2>
                <div class="segmento" role="group" aria-label="De dónde">
                    <button type="button" wire:click="$set('origen', 'compu')" aria-pressed="{{ $origen === 'compu' ? 'true' : 'false' }}">Desde la compu</button>
                    <button type="button" wire:click="$set('origen', 'drive')" aria-pressed="{{ $origen === 'drive' ? 'true' : 'false' }}">Desde Drive</button>
                </div>
                <button type="button" class="boton" wire:click="$set('subir', false)">Cerrar</button>
            </div>

            @if ($origen === 'compu')
                <label class="etiqueta mt-4" for="archivos-matriz">PDF o Excel (.xlsx) · puedes elegir varios</label>
                <input id="archivos-matriz" type="file" multiple accept=".pdf,.xlsx,application/pdf" wire:model="archivos" class="campo py-2.5">
                @error('archivos.*')<p class="mt-2 text-base text-rojo">{{ $message }}</p>@enderror
                <div class="mt-3 flex items-center gap-3">
                    <p class="text-base text-texto-2" wire:loading wire:target="archivos">Subiendo…</p>
                    <p class="text-base text-texto-2" wire:loading wire:target="subirArchivos">Leyendo las matrices…</p>
                    <button type="button" class="boton ml-auto" wire:click="subirArchivos" @disabled(! $archivos) wire:loading.attr="disabled">Leer {{ count($archivos) ?: '' }} archivo(s)</button>
                </div>
            @else
                <label class="etiqueta mt-4" for="buscar-drive">Busca el PDF en Drive por clave o nombre (mínimo 3 letras)</label>
                <input id="buscar-drive" type="search" class="campo" wire:model.live.debounce.300ms="buscarDrive" placeholder="Ej. 2-1-0072-0008 o MATRIZ">
                @if ($drive->isNotEmpty())
                    <ul class="mt-3 max-h-80 divide-y divide-borde overflow-y-auto rounded-caja border border-borde">
                        @foreach ($drive as $pl)
                            <li wire:key="drive-{{ $pl->id }}"><label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 hover:bg-fondo">
                                <input type="checkbox" class="size-5 accent-rojo" value="{{ $pl->id }}" wire:model.live="elegidos">
                                <span class="min-w-0 flex-1"><span class="block truncate font-medium">{{ $pl->nombre }}</span>
                                    <span class="block text-sm text-texto-2">{{ $pl->carpeta ?: 'Sin carpeta' }} · {{ $pl->revision }}</span></span>
                            </label></li>
                        @endforeach
                    </ul>
                @elseif (mb_strlen(trim($buscarDrive)) >= 3)
                    <p class="mt-3 text-base text-texto-2">No hay archivos con ese nombre en el catálogo de Drive.</p>
                @endif
                <div class="mt-3 flex items-center gap-3">
                    <p class="text-base text-texto-2" wire:loading wire:target="agregarDeDrive">Bajando y leyendo…</p>
                    <button type="button" class="boton ml-auto" wire:click="agregarDeDrive" @disabled(! $elegidos)>Agregar seleccionados ({{ count($elegidos) }})</button>
                </div>
            @endif

            @if ($resultados)
                <ul class="mt-4 space-y-2">
                    @foreach ($resultados as $r)
                        <li @class(['aviso-ok' => $r['ok'], 'aviso-error' => ! $r['ok']])>
                            <strong>{{ $r['nombre'] }}:</strong> {{ $r['mensaje'] }}
                            @if ($r['id'])<a class="enlace ml-2" href="{{ route('matrices.detalle', $r['id']) }}" wire:navigate>Revisar →</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if (! $hay || ($matrices->isEmpty() && $buscar === '' && $estado === ''))
        <x-vacio texto="Todavía no hay matrices. Sube la matriz de corte que hizo ingeniería (PDF o Excel) para empezar.">
            <button type="button" class="boton" wire:click="$set('subir', true)">Subir matriz</button>
        </x-vacio>
    @else
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <input type="search" wire:model.live.debounce.300ms="buscar" class="campo w-80 max-w-full" placeholder="Buscar clave, modelo o cliente…" aria-label="Buscar">
            <div class="segmento" role="group" aria-label="Estado">
                <button type="button" wire:click="$set('estado', '')" aria-pressed="{{ $estado === '' ? 'true' : 'false' }}">Todas</button>
                <button type="button" wire:click="$set('estado', 'revisar')" aria-pressed="{{ $estado === 'revisar' ? 'true' : 'false' }}">Por revisar</button>
                <button type="button" wire:click="$set('estado', 'aprobadas')" aria-pressed="{{ $estado === 'aprobadas' ? 'true' : 'false' }}">Aprobadas</button>
            </div>
        </div>
        <div class="caja overflow-hidden">
            <table class="tabla tabla-tarjetas">
                <thead><tr><th>Clave</th><th>Modelo</th><th>Cliente</th><th>Piezas</th><th>Horas por mueble</th><th>Estado</th><th><span class="sr-only">Ver</span></th></tr></thead>
                <tbody>
                @forelse ($matrices as $m)
                    @php $c = $m->calculo(); @endphp
                    <tr wire:key="matriz-{{ $m->id }}">
                        <td data-titulo="Clave" class="font-mono">{{ $m->clave }}</td>
                        <td data-titulo="Modelo"><span><span class="block font-medium">{{ $m->modelo ?: '—' }}</span><span class="block text-sm text-texto-2">versión {{ $m->version }}</span></span></td>
                        <td data-titulo="Cliente">{{ $m->cliente ?: '—' }}</td>
                        <td data-titulo="Piezas" class="cifras">{{ number_format($c['piezas']) }}</td>
                        <td data-titulo="Horas por mueble" class="cifras">{{ CalculoMatriz::horas($c['horas']) }}</td>
                        <td data-titulo="Estado"><x-estado :valor="$m->estado" /></td>
                        <td class="text-right"><a href="{{ route('matrices.detalle', $m) }}" wire:navigate class="boton">Ver →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-texto-2">No hay matrices con estos filtros.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
