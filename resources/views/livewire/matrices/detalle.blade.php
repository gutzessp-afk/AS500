@php
    use App\Matriz\CalculoMatriz;
    use App\Support\Fechas;
    $m = $matriz;
@endphp
<div>
    <x-titulo :titulo="$m->clave.($m->modelo ? ' · '.$m->modelo : '')" :atras="route('matrices')">
        <x-slot:subtitulo>
            <x-estado :valor="$m->estado" />
            <span>Cliente {{ $m->cliente ?: '—' }} · versión {{ $m->version }} · subida el {{ Fechas::corta($m->creado_en) }} por {{ $m->subida_por ?: '—' }}</span>
            @if ($m->aprobada_en)<span>· aprobada el {{ Fechas::corta($m->aprobada_en) }} por {{ $m->aprobada_por }}</span>@endif
            @if ($m->metodo === 'IA')<span class="font-medium text-ambar">· leída con IA</span>@endif
        </x-slot:subtitulo>
    </x-titulo>

    @if ($mensaje)<div class="aviso-ok mb-4">{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif

    @if ($avisos && $m->editable())
        <div class="aviso-alerta mb-5">
            <p class="font-semibold">Cosas por revisar ({{ count($avisos) }})</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5">@foreach ($avisos as $a)<li>{{ $a }}</li>@endforeach</ul>
        </div>
    @endif

    @if ($corrigiendo)
        <form wire:submit="guardarEncabezado" class="caja mb-5 grid gap-4 p-4 sm:grid-cols-4 sm:items-end">
            <div><label class="etiqueta" for="e-clave">Clave del modelo</label><input id="e-clave" class="campo font-mono" wire:model="encabezado.clave" placeholder="2-1-0072-0008"></div>
            <div><label class="etiqueta" for="e-modelo">Nombre del modelo</label><input id="e-modelo" class="campo" wire:model="encabezado.modelo"></div>
            <div><label class="etiqueta" for="e-cliente">Cliente</label><input id="e-cliente" class="campo" wire:model="encabezado.cliente"></div>
            <button class="boton">Guardar datos</button>
        </form>
    @endif

    {{-- Números --}}
    <p class="text-xl"><strong class="cifras">{{ number_format($c['piezas']) }}</strong> piezas · <strong class="cifras">{{ CalculoMatriz::horas($c['horas']) }}</strong> por mueble · <strong class="cifras">{{ $c['turnos'] }}</strong> turnos</p>

    {{-- Botones --}}
    <div class="mt-4 flex flex-wrap gap-2.5">
        <x-menu-descarga etiqueta="Descargar despiece (ingeniería)" icono="excel"
            :excel="route('matrices.despiece', [$m, 'xlsx'])" :pdf="route('matrices.despiece', [$m, 'pdf'])" textoPdf="PDF" />
        <x-menu-descarga etiqueta="Descargar orden de producción (planta)" icono="descargar"
            :excel="route('matrices.orden', [$m, 'xlsx'])" :pdf="route('matrices.orden', [$m, 'pdf'])" />
        @if ($m->editable() && ! $corrigiendo)
            <button type="button" class="boton" wire:click="$set('corrigiendo', true)">Corregir clave o nombre</button>
        @endif
        @if ($m->editable())
            <button type="button" class="boton-rojo ml-auto" wire:click="aprobar" wire:confirm="¿Aprobar la matriz {{ $m->clave }}? Las casillas se bloquean y los pedidos ya la pueden usar.">Aprobar</button>
        @elseif ($m->estado === 'APROBADA')
            <button type="button" class="boton-rojo ml-auto" wire:click="nuevaVersion" wire:confirm="Se crea la versión {{ $m->version + 1 }} para corregirla. La aprobada se sigue usando hasta que apruebes la nueva.">Crear nueva versión</button>
        @endif
    </div>

    @if ($versiones->count() > 1)
        <p class="mt-3 text-base text-texto-2">Versiones:
            @foreach ($versiones as $v)
                <a href="{{ route('matrices.detalle', $v->id) }}" wire:navigate @class(['enlace' => $v->id !== $m->id, 'font-semibold text-negro' => $v->id === $m->id])>{{ $v->version }} ({{ \App\Support\Estado::etiqueta($v->estado) }})</a>@if (! $loop->last) · @endif
            @endforeach
        </p>
    @endif

    {{-- Pestañas --}}
    <div class="mt-6 flex gap-6 border-b border-borde" role="tablist">
        <button type="button" class="pestana" role="tab" aria-selected="{{ $pestana === 'piezas' ? 'true' : 'false' }}" wire:click="$set('pestana', 'piezas')">Piezas</button>
        <button type="button" class="pestana" role="tab" aria-selected="{{ $pestana === 'areas' ? 'true' : 'false' }}" wire:click="$set('pestana', 'areas')">Por área</button>
    </div>

    @if ($pestana === 'piezas')
        @if ($soloArea && isset($areas[$soloArea]))
            <p class="mt-4 flex flex-wrap items-center gap-3 text-base">Solo las piezas que pasan por <strong>{{ $areas[$soloArea]['nombre'] }}</strong>
                <button type="button" class="boton" wire:click="$set('soloArea', '')">Ver todas</button></p>
        @elseif ($m->editable())
            <p class="mt-4 text-base text-texto-2">Marca las áreas por las que pasa cada pieza; al cambiar una casilla se recalculan las horas. * Soldar se guarda pero no suma horas.</p>
        @endif
        <div class="caja mt-3 overflow-hidden" wire:loading.class="opacity-60" wire:target="cambiarArea">
            @include('livewire.matrices._piezas', ['datos' => $m->datos, 'areas' => $areas, 'editable' => $m->editable(), 'muebles' => 1, 'soloArea' => $soloArea ?: null])
        </div>
    @else
        @include('livewire.matrices._por-area', ['porArea' => $c['por_area'], 'areas' => $areas, 'piezas' => $c['piezas'], 'horas' => $c['horas'], 'verArea' => true])
    @endif
</div>
