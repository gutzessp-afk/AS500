{{-- Panel negro con la lista de matrices y el detalle rojo de la elegida.
     Lo usan el Inicio ("Producción en curso") y la pantalla de Matriz corte.
     Variables: $titulo, $matrices (Tablero::matrices), $detalle (renglón elegido o null), $pestanas ([clave => [texto, conteo]]),
                $pestana (activa), $vacio (texto cuando no hay matrices). El componente Livewire tiene elegir() y verPestana(). --}}
@php
    $chipEstado = fn ($e) => match ($e) {
        'EMITIDA' => ['Emitida', 'Por surtir'],
        'SURTIDA' => ['Surtida', 'En producción'],
        'BORRADOR' => ['Borrador', 'Borrador'],
        'CERRADA' => ['Cerrada', 'Cerrada'],
        default => [ucfirst(mb_strtolower($e)), ''],
    };
@endphp
<x-panel-lista :titulo="$titulo" :conteo="$matrices['existe'] ? count($matrices['lista']).' de '.$matrices['total'] : null">
    <x-slot:pestanas>
        @foreach ($pestanas as $clave => [$texto, $conteo])
            <button type="button" wire:click="verPestana('{{ $clave }}')" aria-pressed="{{ $pestana === $clave ? 'true' : 'false' }}">
                {{ $texto }}
                @if ($conteo !== null && $clave !== 'todas')
                    <span @class(['grid size-6 place-items-center rounded-full text-[11px] font-semibold', 'bg-white text-sula' => $pestana === $clave, 'bg-borde-2 text-tenue' => $pestana !== $clave])>{{ $conteo }}</span>
                @endif
            </button>
        @endforeach
    </x-slot:pestanas>

    <x-slot:lista>
        @forelse ($matrices['lista'] as $m)
            @php $actual = $detalle && $detalle['id'] === $m['id']; @endphp
            <button type="button" class="renglon-lista" wire:click="elegir({{ $m['id'] }})" wire:key="m-{{ $m['id'] }}" aria-current="{{ $actual ? 'true' : 'false' }}">
                <span @class(['grid size-11 shrink-0 place-items-center rounded-2xl text-[13px] font-semibold', 'bg-white/20' => $actual, 'bg-tinta-3 text-white/90' => ! $actual])>{{ $m['iniciales'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate font-mono text-[14px] font-semibold">{{ $m['folio'] }}</span>
                    <span @class(['block truncate text-[12.5px]', 'text-white/85' => $actual, 'text-white/55' => ! $actual])>
                        {{ $m['nombre'] }} · <span @class(['font-semibold text-sula-2' => $m['atrasada'] && ! $actual])>{{ $m['entrega_texto'] }}</span>
                    </span>
                </span>
                <span @class(['hidden rounded-full px-3 py-1 text-[12px] font-medium sm:inline', 'bg-white text-sula' => $actual, 'border border-white/15 text-white/85' => ! $actual])>{{ $chipEstado($m['estado'])[0] }}</span>
                <span class="cifras w-14 shrink-0 text-right text-[15px] font-semibold">{{ number_format($m['horas'], 1) }} h</span>
            </button>
        @empty
            <div class="rounded-renglon border border-dashed border-white/15 p-6 text-center text-sm text-white/60">{{ $vacio }}</div>
        @endforelse
    </x-slot:lista>

    @if ($detalle)
        <x-detalle-rojo>
            <x-slot:encabezado>
                <div class="min-w-0">
                    <p class="text-[13px] text-white/75">Detalle de la matriz</p>
                    <p class="mt-1 flex flex-wrap items-center gap-2.5">
                        <span class="font-mono text-[26px] leading-tight font-semibold tracking-tight">{{ $detalle['folio'] }}</span>
                        <span class="rounded-full bg-white/20 px-3 py-0.5 text-[12px] font-medium">{{ $chipEstado($detalle['estado'])[0] }}</span>
                    </p>
                </div>
                <div class="min-w-0">
                    <p class="text-[13px] text-white/75">Proyecto</p>
                    <p class="mt-1 truncate text-[22px] font-bold tracking-wide">{{ $detalle['nombre'] }}</p>
                    <p class="text-[12.5px] text-white/75">{{ $detalle['proyecto'] }} · {{ $detalle['modelos'] }} de {{ $detalle['modelos_total'] }} modelos</p>
                </div>
                <div class="min-w-0">
                    <p class="text-[13px] text-white/75">Responsable</p>
                    <div class="mt-1.5 flex items-center gap-2.5">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-tinta text-xs font-semibold uppercase ring-2 ring-white/30">{{ mb_substr($detalle['responsable'], 0, 2) }}</span>
                        <span class="min-w-0 leading-tight">
                            <span class="block truncate font-semibold">{{ $detalle['responsable'] }}</span>
                            <span class="block truncate text-[12.5px] text-white/75">{{ $detalle['cliente'] ?: 'Sin cliente' }}{{ $detalle['entrega'] ? ' · entrega '.$detalle['entrega']->locale('es')->isoFormat('D MMM') : '' }}</span>
                        </span>
                    </div>
                </div>
            </x-slot:encabezado>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @forelse ($detalle['areas'] as $a)
                    <div class="vidrio relative p-4">
                        <x-icono nombre="flecha" class="absolute top-3.5 right-3.5 size-4 -rotate-45 text-white/70" />
                        <p class="cifras text-[26px] leading-none font-semibold">
                            @if ($a['horas'] !== null)
                                {{ number_format((float) $a['horas'], 2) }}<span class="ml-1 text-sm font-normal text-white/75">h</span>
                            @else
                                {{ number_format((float) $a['piezas']) }}<span class="ml-1 text-sm font-normal text-white/75">pzas</span>
                            @endif
                        </p>
                        <p class="mt-5 text-[13.5px]">{{ $a['nombre'] }}@if ($a['horas'] !== null) · {{ number_format((float) $a['piezas']) }} pzas @endif</p>
                        <p class="text-[12px] text-white/70">{{ $a['segundos_pieza'] ? rtrim(rtrim($a['segundos_pieza'], '0'), '.').' s por pieza' : 'sin tiempo medido' }}</p>
                    </div>
                @empty
                    <div class="vidrio p-4 text-sm text-white/80 sm:col-span-3">Todavía no hay piezas con procesos marcados.</div>
                @endforelse
                <a href="{{ route('matriz.editor', $detalle['id']) }}" wire:navigate class="relative grid place-items-center rounded-2xl border border-dashed border-white/40 p-4 text-center transition hover:bg-white/10">
                    <x-icono nombre="mas" class="absolute top-3.5 right-3.5 size-4 text-white/80" />
                    <span>
                        <span class="block text-[14px]">Ver las 6 áreas</span>
                        @if ($detalle['otras_areas'])<span class="mt-1 block text-[12px] text-white/75">{{ implode(' · ', $detalle['otras_areas']) }}</span>@endif
                    </span>
                </a>
            </div>

            <x-slot:pie>
                <div><p class="text-[13px] text-white/75">Muebles</p><p class="cifras text-[24px] font-semibold">{{ number_format($detalle['muebles']) }}</p></div>
                <div><p class="text-[13px] text-white/75">Piezas</p><p class="cifras text-[24px] font-semibold">{{ number_format($detalle['piezas']) }}</p></div>
                <div><p class="text-[13px] text-white/75">Horas de proceso</p><p class="cifras text-[24px] font-semibold">{{ number_format($detalle['horas'], 2) }} h</p></div>
            </x-slot:pie>
            <x-slot:botones>
                <a href="{{ route('matriz.pdf', $detalle['id']) }}" target="_blank" class="grid size-12 place-items-center rounded-full border border-white/40 transition hover:bg-white/10" title="Ver PDF"><x-icono nombre="pdf" class="size-5" /></a>
                <a href="{{ route('matriz.editor', $detalle['id']) }}" wire:navigate class="grid size-12 place-items-center rounded-full border border-white/40 transition hover:bg-white/10" title="Abrir y programar"><x-icono nombre="calendario" class="size-5" /></a>
                <a href="{{ route('matriz.excel', $detalle['id']) }}" class="inline-flex h-12 items-center gap-2.5 rounded-full bg-white px-6 text-[15px] font-semibold text-tinta shadow-flota transition hover:bg-hoja">
                    <x-icono nombre="excel" class="size-5" /> Descargar Excel
                </a>
            </x-slot:botones>
        </x-detalle-rojo>
    @else
        <div class="degradado-rojo grid min-h-72 place-items-center rounded-tarjeta p-8 text-center text-white">
            <div>
                <x-icono nombre="corte" class="mx-auto size-10 text-white/80" />
                <p class="mt-3 text-lg font-semibold">{{ $vacio }}</p>
                @if (Route::has('matriz'))
                    <a href="{{ route('matriz', ['nueva' => 1]) }}" wire:navigate class="mt-4 inline-flex h-11 items-center gap-2 rounded-full bg-white px-5 font-semibold text-tinta">
                        <x-icono nombre="mas" class="size-4" /> Nueva matriz
                    </a>
                @endif
            </div>
        </div>
    @endif
</x-panel-lista>
