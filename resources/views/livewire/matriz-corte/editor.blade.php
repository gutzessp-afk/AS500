{{-- Editor de la matriz de corte (docs/diseno-as500/matriz-detalle.png) --}}
@use('App\Support\Formato', 'F')
@php
    $m = $matriz;
    $n = fn ($v) => $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $tp = $r['tiempos'];
    $ind = $r['indicadores'];
    $maxPiezas = max(1, ...array_values(array_map(fn ($t) => (float) $t['piezas'], $tp['por_proceso'])), ...[1]);
    $chip = match ($m->estado) {
        'BORRADOR' => 'chip-gris', 'EMITIDA' => 'chip-sula', 'SURTIDA' => 'chip-negro', 'CERRADA' => 'chip-ok', default => 'chip-gris',
    };
    $modelos = collect($r['arbol']);
    $conCantidad = $modelos->where('cantidad', '>', 0);
    $enCero = $modelos->where('cantidad', 0)->count();
    $columnas = count($catalogo);
    $claro = fn ($hex) => in_array(strtolower($hex), ['#a1a1aa', '#d4d4d8', '#e4e4e7'], true);
@endphp

<div>
    <x-titulo :titulo="$m->nombre" :atras="route('matriz')">
        <x-slot:subtitulo>
            <span class="font-mono text-tinta/80">{{ $m->folio ?? 'Borrador' }}</span>
            <span>· proyecto {{ $m->proyecto }} · {{ $r['ficha']['modelos_con_cantidad'] }} de {{ $r['ficha']['modelos_total'] }} modelos · {{ number_format($ind['muebles']) }} muebles</span>
            @if ($m->entrega)<span>· entrega {{ F::fecha($m->entrega) }}</span>@endif
            <span class="chip {{ $chip }}">{{ $m->estado === 'EMITIDA' ? 'Emitida' : $estados[$m->estado] }}</span>
        </x-slot:subtitulo>

        <a href="{{ route('matriz.pdf', $m) }}" target="_blank" class="boton h-13 px-6 text-[15px]"><x-icono nombre="pdf" class="size-5" /> PDF</a>
        @if ($inventario || $m->estado === 'SURTIDA')
            <a href="#contra-inventario" class="boton h-13 px-6 text-[15px]"><x-icono nombre="inventario" class="size-5" /> Contra inventario</a>
        @endif
        <a href="{{ route('matriz.excel', $m) }}" class="boton-rojo h-13 px-6 text-[15px]"><x-icono nombre="excel" class="size-5" /> Descargar Excel</a>
    </x-titulo>

    {{-- Acciones según estado --}}
    @if ($m->estado !== 'CERRADA' && $m->estado !== 'CANCELADA')
        <div class="-mt-3 mb-6 flex flex-wrap items-center gap-2.5">
            @if ($borrador)
                <button type="button" wire:click="abrirVentana('emitir')" class="boton-negro h-11 px-5"><x-icono nombre="ok" class="size-4" /> Emitir</button>
            @endif
            @if ($m->estado === 'EMITIDA' && \App\Support\Tablero::hay('inventario_movimientos'))
                <button type="button" wire:click="abrirVentana('surtir')" class="boton-negro h-11 px-5"><x-icono nombre="caja" class="size-4" /> Surtir</button>
            @endif
            @if ($m->estado === 'SURTIDA')
                <button type="button" wire:click="abrirVentana('cerrar')" class="boton-negro h-11 px-5"><x-icono nombre="ok" class="size-4" /> Cerrar matriz</button>
            @endif
            @if (in_array($m->estado, ['BORRADOR', 'EMITIDA'], true))
                <button type="button" wire:click="abrirVentana('cancelar')" class="boton h-11 px-5 text-tenue hover:text-sula">Cancelar matriz</button>
            @endif
            @if ($conAvance)
                <span class="ml-auto flex items-center gap-3 text-[13px] text-tenue">
                    Avance {{ $n($hechasTotal) }} de {{ $n($producir) }} piezas
                    <span class="h-2 w-40 overflow-hidden rounded-full bg-borde"><span class="block h-full rounded-full bg-sula" style="width: {{ $pctAvance }}%"></span></span>
                    <span class="font-semibold text-tinta">{{ $pctAvance }}%</span>
                </span>
            @endif
        </div>
    @endif
    @if ($m->estado === 'CANCELADA')
        <div class="aviso-error mb-4">Cancelada: {{ $m->cancelada_motivo }}</div>
    @endif

    @if ($mensaje)<div class="aviso-ok mb-4 flex items-center gap-2"><x-icono nombre="ok" class="size-4" />{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4 flex items-center gap-2"><x-icono nombre="alerta" class="size-4" />{{ $error }}</div>@endif

    {{-- Lectura de despieces en el proceso de fondo: la pantalla se pone al día sola cada 5 s --}}
    @if ($borrador && ($ind['leyendo'] ?? 0) > 0)
        @php
            $totalLectura = max((int) ($m->parametros['lectura']['planos'] ?? 0), $ind['leyendo']);
            $listos = $totalLectura - $ind['leyendo'];
            $actual = $modelos->firstWhere('despiece_estado', 'LEYENDO');
        @endphp
        <div wire:poll.5s class="tarjeta mb-4 flex flex-wrap items-center gap-4 p-4">
            <span class="grid size-10 place-items-center rounded-xl bg-tinta text-white"><x-icono nombre="ia" class="size-5" /></span>
            <div class="min-w-0 flex-1">
                <p class="text-[14.5px] font-semibold">Leyendo {{ min($listos + 1, $totalLectura) }} de {{ $totalLectura }} planos…</p>
                <p class="truncate text-[12.5px] text-tenue">{{ $actual ? $actual['clave'].' · '.($actual['progreso'] ?? 'en la fila') : '' }} · la matriz se completa sola conforme termina cada lectura</p>
            </div>
            <span class="h-2 w-48 overflow-hidden rounded-full bg-borde"><span class="block h-full rounded-full bg-sula" style="width: {{ $totalLectura ? round($listos * 100 / $totalLectura) : 0 }}%"></span></span>
        </div>
    @endif
    @if ($borrador && ($ind['sin_aprobar'] ?? 0) > 0)
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl border border-alerta/30 bg-alerta/5 px-4 py-3 text-[13.5px]">
            <x-icono nombre="alerta" class="size-4 text-alerta" />
            <span><b>{{ $ind['sin_aprobar'] }}</b> {{ $ind['sin_aprobar'] === 1 ? 'modelo' : 'modelos' }} con despiece sin aprobar. Puedes revisar el PDF y el Excel (salen con marca «BORRADOR · SIN APROBAR»); para emitir, todos deben estar aprobados.</span>
            @if (($ind['despieces']['SIN_APROBAR'] ?? 0) > 0)
                <button type="button" wire:click="aprobarRevisados" wire:confirm="Se aprueban los despieces en revisión que no tengan avisos en rojo. ¿Seguir?"
                        class="boton ml-auto h-9 px-4 text-[13px]"><x-icono nombre="ok" class="size-4" /> Aprobar todos los revisados</button>
            @endif
        </div>
    @endif

    {{-- 6 tarjetas de área + tiempo de fabricación --}}
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-7">
        @foreach ($tp['por_proceso'] as $clave => $t)
            <div class="tarjeta p-5">
                <p class="flex items-center gap-2 text-[14px] font-medium"><span class="size-2.5 rounded-full" style="background: {{ $t['color'] }}"></span>{{ $t['nombre'] }}</p>
                <p class="cifras mt-3 text-[30px] leading-none font-semibold">{{ $n($t['piezas']) }}</p>
                <p class="mt-2 text-[12.5px] text-tenue">
                    @if ($t['horas'] !== null){{ $t['horas'] }} h · {{ $n($t['segundos_pieza']) }} s/pza @else sin tiempo medido @endif
                </p>
                <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-borde"><div class="h-full rounded-full" style="width: {{ round((float) $t['piezas'] * 100 / $maxPiezas) }}%; background: {{ $t['color'] }}"></div></div>
            </div>
        @endforeach
        <div class="col-span-2 rounded-tarjeta bg-tinta p-5 text-white shadow-flota sm:col-span-1 xl:col-span-1">
            <p class="flex items-center gap-2 text-[14px] font-medium text-white/85"><x-icono nombre="reloj" class="size-4" /> Tiempo de fabricación</p>
            <p class="cifras mt-3 text-[30px] leading-none font-semibold">{{ $tp['total_horas'] }} h</p>
            <p class="mt-2 text-[12.5px] text-white/60">{{ number_format((float) $tp['total_segundos']) }} s · {{ $tp['turnos'] }} turnos de 8 h</p>
        </div>
    </div>

    {{-- Por confirmar --}}
    @if ($r['por_confirmar'])
        <details class="tarjeta mt-4 p-5" @if ($borrador && $ind['bloqueos']) open @endif>
            <summary class="flex cursor-pointer items-center gap-2 text-[14px] font-semibold">
                <x-icono nombre="alerta" class="size-4 text-sula" />
                {{ count($r['por_confirmar']) }} pieza(s) por confirmar
                @if ($ind['bloqueos'])<span class="chip chip-sula">{{ $ind['bloqueos'] }} no dejan emitir</span>@endif
                @if ($ind['sin_procesos'])<span class="chip chip-gris">{{ $ind['sin_procesos'] }} sin procesos marcados</span>@endif
            </summary>
            <ul class="mt-3 grid gap-1 text-[13px] md:grid-cols-2">
                @foreach ($r['por_confirmar'] as $x)
                    <li class="flex items-baseline gap-2">
                        <span @class(['shrink-0 font-mono', 'text-sula' => $x['bloquea'], 'text-tenue' => ! $x['bloquea']])>{{ $x['codigo'] ?: '—' }}</span>
                        <span class="min-w-0 truncate">{{ $x['descripcion'] }} · <span class="text-tenue">{{ $x['aviso'] }}</span></span>
                        @if ($x['plano_id'])
                            <a href="{{ route('produccion.plano', $x['plano_id']) }}" wire:navigate class="ml-auto shrink-0 text-[12px] font-medium text-sula hover:underline">Corregir piezas</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    {{-- Modelos y cantidades --}}
    <details class="tarjeta mt-4 p-5" @if ($borrador && ! $conCantidad->count()) open @endif>
        <summary class="flex cursor-pointer flex-wrap items-center gap-3">
            <span class="text-[15px] font-semibold">Modelos y cantidades</span>
            <span class="text-[13px] text-tenue">{{ $r['ficha']['modelos_con_cantidad'] }} de {{ $r['ficha']['modelos_total'] }} modelos · {{ number_format($ind['muebles']) }} muebles</span>
        </summary>
        <div class="mt-4 grid gap-x-6 gap-y-1.5 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($modelosInfo as $mo)
                @php $am = collect($r['arbol'])->firstWhere('modelo_id', $mo->id) ?? []; @endphp
                <div class="flex items-center gap-3 rounded-renglon px-2 py-1.5 hover:bg-hoja" wire:key="cant-{{ $mo->id }}">
                    <span class="w-36 shrink-0 font-mono text-[13px] font-semibold text-sula">{{ $mo->grupo ? substr($mo->plano->clave, 0, 8).'-'.$mo->grupo : $mo->plano->clave }}</span>
                    <a href="{{ route('produccion.plano', $mo->plano_id) }}" wire:navigate class="min-w-0 flex-1 truncate text-[13px] hover:text-sula" title="{{ $mo->plano->nombre }}">
                        {{ $am['descripcion'] ?? $mo->plano->nombre }}
                    </a>
                    @if ($borrador && isset($am['despiece_estado']) && $am['despiece_estado'] !== 'APROBADO')
                        <x-chip-estado-despiece :estado="$am['despiece_estado']" />
                    @endif
                    @if ($borrador)
                        <input type="number" min="0" step="1" wire:model="cantidades.{{ $mo->id }}" wire:change="cantidad({{ $mo->id }})"
                               class="campo h-9 w-20 text-right font-mono" aria-label="Muebles de {{ $mo->plano->clave }}">
                    @else
                        <span class="w-20 text-right font-mono font-semibold">{{ $mo->cantidad }}</span>
                    @endif
                </div>
            @endforeach
        </div>
        @if ($borrador)
            <div class="mt-4 flex items-center justify-between border-t border-borde-2 pt-3 text-[13px]">
                <button type="button" wire:click="ponerCeros" wire:confirm="¿Poner todas las cantidades en 0?" class="font-medium text-tenue hover:text-sula">Poner todo en 0</button>
                <span>Total: <b>{{ number_format($ind['muebles']) }}</b> muebles</span>
            </div>
        @endif
    </details>

    {{-- Tabla de la matriz --}}
    <section class="tarjeta mt-4 overflow-hidden p-0">
        <div class="flex flex-wrap items-center gap-4 px-6 py-5">
            <x-icono nombre="corte" class="size-5" />
            <div class="min-w-0 flex-1">
                <h2 class="text-[16px] font-semibold">Matriz de corte · procesos</h2>
                <p class="text-[13px] text-tenue">Cant. total = cant. × subensamble × muebles del modelo. Cada X lleva la cantidad total de esa pieza.@if ($borrador) Clic en una celda para marcar o quitar el proceso.@endif</p>
            </div>
            <select wire:model.live="vista" class="pildora pr-8" aria-label="Agrupar">
                <option value="modelo">Por modelo</option>
                <option value="material">Por material</option>
            </select>
            <button type="button" wire:click="$toggle('mostrarCeros')" class="pildora">Ocultar modelos en 0 @if (! $mostrarCeros)✓@endif</button>
        </div>

        <div class="overflow-x-auto">
            @if ($vista === 'modelo')
                <table class="w-full min-w-[1100px] text-[13.5px]">
                    <thead class="tabla-cabecera">
                        <tr>
                            <th class="px-4 py-3 text-left">Descripción</th>
                            <th class="px-3 py-3 text-left">Material</th>
                            <th class="px-3 py-3 text-right">Cant.</th>
                            <th class="px-3 py-3 text-right">Largo mm</th>
                            <th class="px-3 py-3 text-right">Ancho mm</th>
                            <th class="px-3 py-3 text-right">Pág.</th>
                            <th class="px-3 py-3 text-right">Cant. total</th>
                            @foreach ($catalogo as $clave => $p)
                                <th class="px-2 py-3 text-center" style="color: {{ $claro($p['color']) ? '#6b6b66' : $p['color'] }}" title="{{ $p['segundos'] ? $n($p['segundos']).' s/pza' : 'sin tiempo medido' }}">{{ $p['nombre'] }}</th>
                            @endforeach
                            @if ($conAvance)<th class="px-3 py-3 text-right">Hechas</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($modelos as $mo)
                            @continue($mo['cantidad'] == 0 && ! $mostrarCeros)
                            @php $abierto = $abiertos[$mo['modelo_id']] ?? false; $clave = $mo['grupo'] ? substr($mo['clave'], 0, 8).'-'.$mo['grupo'] : $mo['clave']; @endphp
                            @if ($abierto)
                                <tr class="border-t border-borde" wire:key="mo-{{ $mo['modelo_id'] }}">
                                    <td colspan="{{ 7 + $columnas + ($conAvance ? 1 : 0) }}" class="px-4 pt-5 pb-3">
                                        <button type="button" wire:click="plegar({{ $mo['modelo_id'] }})" class="flex flex-wrap items-center gap-3 text-left">
                                            <span class="rounded-lg border border-sula-borde bg-sula-suave px-2.5 py-1 font-mono text-[13px] text-sula">{{ $clave }}</span>
                                            <span class="text-[16px] font-bold">{{ $mo['descripcion'] }}</span>
                                            <span class="rounded-full bg-tinta px-3 py-1 text-[12px] text-white"><b>{{ $mo['cantidad'] }}</b> muebles</span>
                                            <span class="rounded-full border border-borde-2 px-3 py-1 text-[12px]">{{ number_format((float) $mo['piezas_total']) }} piezas</span>
                                            @if ($mo['despiece_version'] ?? null)<span class="text-[12px] text-tenue">despiece v{{ $mo['despiece_version'] }}</span>@endif
                                            @if ($borrador && isset($mo['despiece_estado']))<x-chip-estado-despiece :estado="$mo['despiece_estado']" />@endif
                                        </button>
                                        @if ($borrador)
                                            @include('livewire.matriz-corte._acciones-despiece', ['mo' => $mo])
                                        @endif
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            @foreach ($mo['subensambles'] as $s)
                                                <span class="rounded-full border border-borde-2 px-3 py-1 text-[12px]">{{ \Illuminate\Support\Str::title(mb_strtolower($s['nombre'])) }} <b>×{{ $s['por_unidad'] }}</b></span>
                                            @endforeach
                                        </div>
                                    </td>
                                </tr>
                                @foreach ($mo['subensambles'] as $s)
                                    <tr class="border-t border-borde bg-hoja/70">
                                        <td colspan="{{ 7 + $columnas + ($conAvance ? 1 : 0) }}" class="px-4 py-2 text-[11.5px] font-medium tracking-wider text-tenue uppercase">
                                            {{ $s['nombre'] }} · ×{{ $s['por_unidad'] }} por mueble · {{ $s['total'] }} en el pedido
                                        </td>
                                    </tr>
                                    @foreach ($s['piezas'] as $pz)
                                        <tr class="border-t border-borde-2 hover:bg-hoja/40" wire:key="pz-{{ $pz['codigo'] }}">
                                            <td class="px-4 py-2.5 font-medium" title="{{ $pz['codigo'] }} · {{ $pz['notas'] }}">
                                                {{ $pz['descripcion'] }}
                                                @if ($pz['avisos'])<span class="ml-1 text-sula" title="{{ implode(' · ', $pz['avisos']) }}">●</span>@endif
                                            </td>
                                            <td class="max-w-56 truncate px-3 py-2.5" title="{{ $pz['material'] }}">{{ $pz['material_texto'] ?: $pz['material'] }}</td>
                                            <td class="cifras px-3 py-2.5 text-right">{{ $pz['por_unidad'] }}</td>
                                            <td class="cifras px-3 py-2.5 text-right">{{ $pz['largo_mm'] == 0 ? '—' : $pz['largo_mm'] }}</td>
                                            <td class="cifras px-3 py-2.5 text-right">{{ $pz['ancho_mm'] == 0 ? '—' : $pz['ancho_mm'] }}</td>
                                            <td class="cifras px-3 py-2.5 text-right text-tenue">{{ $pz['pagina'] ?? '' }}</td>
                                            <td class="cifras px-3 py-2.5 text-right font-bold">{{ $n($pz['total']) }}</td>
                                            @foreach ($catalogo as $clave => $p)
                                                @php $lleva = isset($pz['procesos'][$clave]); @endphp
                                                <td class="px-2 py-1.5 text-center">
                                                    @if ($borrador && $pz['pieza_id'])
                                                        <button type="button" wire:click="marcar({{ $pz['pieza_id'] }}, '{{ $clave }}', {{ $lleva ? 'false' : 'true' }})"
                                                                @class(['inline-grid h-8 w-13 place-items-center rounded-lg text-[12.5px] font-semibold transition', 'text-white' => $lleva, 'bg-hoja text-tenue-2 hover:bg-borde' => ! $lleva])
                                                                @if ($lleva) style="background: {{ $p['color'] }}" @endif
                                                                title="{{ $lleva ? 'Quitar' : 'Marcar' }} {{ $p['nombre'] }}">{{ $lleva ? $n($pz['total']) : '–' }}</button>
                                                    @else
                                                        <span @class(['inline-grid h-8 w-13 place-items-center rounded-lg text-[12.5px] font-semibold', 'text-white' => $lleva, 'bg-hoja text-tenue-2' => ! $lleva])
                                                              @if ($lleva) style="background: {{ $p['color'] }}" @endif>{{ $lleva ? $n($pz['total']) : '–' }}</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            @if ($conAvance)
                                                <td class="px-3 py-1.5 text-right">
                                                    @if ($mo['cantidad'] > 0 && in_array($m->estado, ['EMITIDA', 'SURTIDA'], true))
                                                        <input type="number" min="0" step="1" max="{{ $pz['total'] }}" wire:model="hechas.{{ $pz['codigo'] }}" wire:blur="avance('{{ $pz['codigo'] }}')"
                                                               class="campo h-8 w-20 text-right font-mono" aria-label="Hechas de {{ $pz['codigo'] }}">
                                                    @else
                                                        <span class="cifras">{{ $n($hechas[$pz['codigo']] ?? 0) }}</span>
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                @endforeach
                            @else
                                <tr class="border-t border-borde hover:bg-hoja/50" wire:key="mo-{{ $mo['modelo_id'] }}">
                                    <td colspan="6" class="px-4 py-3">
                                        <button type="button" wire:click="plegar({{ $mo['modelo_id'] }})" class="flex items-center gap-3 text-left">
                                            <span class="text-[10px] text-tenue">▸</span>
                                            <span class="rounded-lg bg-hoja px-2.5 py-1 font-mono text-[13px]">{{ $clave }}</span>
                                            <span class="font-bold">{{ $mo['descripcion'] }}</span>
                                            @if ($borrador && isset($mo['despiece_estado']) && $mo['despiece_estado'] !== 'APROBADO')<x-chip-estado-despiece :estado="$mo['despiece_estado']" />@endif
                                        </button>
                                        @if ($borrador && isset($mo['despiece_estado']) && $mo['despiece_estado'] !== 'APROBADO')
                                            @include('livewire.matriz-corte._acciones-despiece', ['mo' => $mo])
                                        @endif
                                    </td>
                                    <td class="cifras px-3 py-3 text-right font-bold">{{ number_format((float) $mo['piezas_total']) }}</td>
                                    <td colspan="{{ $columnas + ($conAvance ? 1 : 0) }}" class="px-3 py-3 text-[13px] text-tenue">
                                        {{ $mo['cantidad'] }} {{ $mo['cantidad'] == 1 ? 'mueble' : 'muebles' }} · {{ number_format((float) $mo['piezas_total']) }} piezas
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        @if (! $mostrarCeros && $enCero)
                            <tr class="border-t border-borde">
                                <td colspan="{{ 7 + $columnas + ($conAvance ? 1 : 0) }}" class="px-4 py-3 text-[13px] text-tenue">
                                    {{ $enCero }} modelo(s) en 0 ocultos
                                    <button type="button" wire:click="$set('mostrarCeros', true)" class="pildora ml-3 h-8 text-[12.5px]">Mostrar modelos en 0</button>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            @else
                {{-- Por material (para el área de corte) --}}
                <table class="w-full min-w-[1000px] text-[13.5px]">
                    <thead class="tabla-cabecera">
                        <tr>
                            <th class="px-4 py-3 text-left">Código</th>
                            <th class="px-3 py-3 text-left">Pieza</th>
                            <th class="px-3 py-3 text-left">Modelo · subensamble</th>
                            <th class="px-3 py-3 text-right">Por mueble</th>
                            <th class="px-3 py-3 text-right">A producir</th>
                            <th class="px-3 py-3 text-right">Largo</th>
                            <th class="px-3 py-3 text-right">Ancho</th>
                            <th class="px-3 py-3 text-left">Especificaciones</th>
                            <th class="px-3 py-3 text-left">Áreas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($r['grupos'] as $g)
                            <tr class="border-t border-borde bg-hoja/70">
                                <td colspan="9" class="px-4 py-2.5">
                                    <span class="chip chip-sula mr-2">{{ \App\Matriz\ArmadorMatriz::CLASES[$g['clase']] }}</span>
                                    <span class="font-semibold">{{ $g['material'] }}</span>
                                    @if ($g['leyenda'])<span class="ml-1 font-mono text-[12px] text-tenue">({{ $g['leyenda'] }})</span>@endif
                                    <span class="ml-2 text-[12.5px] text-tenue">{{ $n($g['piezas_total']) }} piezas · {{ implode(', ', $g['areas']) ?: 'sin áreas' }}</span>
                                </td>
                            </tr>
                            @foreach ($g['filas'] as $f)
                                <tr class="border-t border-borde-2">
                                    <td class="px-4 py-2 font-mono text-[12.5px]">{{ $f['codigo'] }}</td>
                                    <td class="px-3 py-2 font-medium">{{ $f['descripcion'] }}</td>
                                    <td class="px-3 py-2 text-tenue">{{ $f['modelo'] }} · {{ $f['subensamble'] }}</td>
                                    <td class="cifras px-3 py-2 text-right">{{ $f['por_mueble'] }}</td>
                                    <td class="cifras px-3 py-2 text-right font-bold">{{ $n($f['total']) }}</td>
                                    <td class="cifras px-3 py-2 text-right">{{ $f['largo_mm'] == 0 ? '—' : $f['largo_mm'] }}</td>
                                    <td class="cifras px-3 py-2 text-right">{{ $f['ancho_mm'] == 0 ? '—' : $f['ancho_mm'] }}</td>
                                    <td class="px-3 py-2 text-[12.5px]">{{ $f['especificaciones'] }}</td>
                                    <td class="px-3 py-2">
                                        @foreach ($f['procesos'] as $c)
                                            <span class="mr-1 inline-block rounded-md px-1.5 py-0.5 text-[11px] font-semibold text-white" style="background: {{ $catalogo[$c]['color'] ?? '#a1a1aa' }}">{{ $catalogo[$c]['nombre'] ?? $c }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="9" class="px-4 py-10 text-center text-tenue">Pon cantidades a los modelos para ver las piezas por material.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>

        {{-- Pie negro: tiempo de fabricación --}}
        <div class="flex flex-wrap items-center gap-x-8 gap-y-4 bg-tinta px-6 py-5 text-white">
            <span class="text-[14px] font-bold tracking-wider">TIEMPO DE FABRICACIÓN</span>
            @foreach ($tp['por_proceso'] as $t)
                <span class="min-w-24">
                    <span class="block text-[12px] text-white/60">{{ $t['nombre'] }}</span>
                    <span class="cifras text-[19px] font-semibold">{{ $n($t['piezas']) }}</span>
                    <span class="text-[12.5px] text-white/60">{{ $t['horas'] !== null ? $t['horas'].' h' : 'pzas' }}</span>
                </span>
            @endforeach
            <span class="ml-auto rounded-2xl bg-sula px-5 py-3 shadow-rojo">
                <span class="block text-[12px] text-white/80">Total con tiempo</span>
                <span class="cifras text-[20px] font-semibold">{{ $tp['total_horas'] }} h</span>
            </span>
        </div>
    </section>

    {{-- Tarjetas de abajo --}}
    <div class="mt-4 grid gap-4 xl:grid-cols-3">
        {{-- Ficha --}}
        <section class="tarjeta p-6">
            <h2 class="mb-4 text-[16px] font-semibold">Ficha</h2>
            @if ($borrador || in_array($m->estado, ['EMITIDA', 'SURTIDA'], true))
                <form wire:submit="guardarFicha" class="grid gap-3 sm:grid-cols-2">
                    @if ($borrador)
                        <label class="sm:col-span-2"><span class="etiqueta">Nombre</span><input wire:model="ficha.nombre" class="campo mt-1 w-full uppercase"></label>
                        <label><span class="etiqueta">Cliente</span><input wire:model="ficha.cliente" class="campo mt-1 w-full"></label>
                        <label><span class="etiqueta">Pedido / OT</span><input wire:model="ficha.pedido" class="campo mt-1 w-full"></label>
                    @else
                        <p class="text-[13.5px]"><span class="etiqueta block">Cliente</span>{{ $m->cliente ?: '—' }}</p>
                        <p class="text-[13.5px]"><span class="etiqueta block">Pedido / OT</span>{{ $m->pedido ?: '—' }}</p>
                    @endif
                    <label><span class="etiqueta">Entrega</span><input type="date" wire:model="ficha.entrega" class="campo mt-1 w-full"></label>
                    <label><span class="etiqueta">Programada para</span><input type="date" wire:model="ficha.programada_para" class="campo mt-1 w-full"></label>
                    <label class="sm:col-span-2"><span class="etiqueta">Notas</span><textarea wire:model="ficha.notas" rows="2" class="campo mt-1 w-full"></textarea></label>
                    <div class="flex items-center justify-between sm:col-span-2">
                        <span class="text-[12.5px] text-tenue">Acabado: {{ $r['ficha']['acabado'] ?? '—' }}</span>
                        <button class="boton-negro h-10 px-5">Guardar</button>
                    </div>
                </form>
            @else
                <dl class="grid grid-cols-2 gap-3 text-[13.5px]">
                    <div><dt class="etiqueta">Cliente</dt><dd>{{ $m->cliente ?: '—' }}</dd></div>
                    <div><dt class="etiqueta">Pedido</dt><dd>{{ $m->pedido ?: '—' }}</dd></div>
                    <div><dt class="etiqueta">Entrega</dt><dd>{{ F::fecha($m->entrega) }}</dd></div>
                    <div><dt class="etiqueta">Emitida</dt><dd>{{ F::fecha($m->emitida_en) }} · {{ $m->emitida_por }}</dd></div>
                </dl>
            @endif
            <div class="mt-5 rounded-renglon bg-tinta px-5 py-4 text-white">
                <span class="text-[12.5px] text-white/70">A producir</span>
                <p class="cifras text-[24px] font-semibold">{{ number_format($ind['muebles']) }} muebles · {{ $n($ind['piezas']) }} piezas</p>
            </div>
        </section>

        {{-- Tiempos estándar + parámetros --}}
        <section class="tarjeta p-6">
            <h2 class="mb-1 text-[16px] font-semibold">Tiempos estándar</h2>
            <p class="mb-4 text-[12.5px] text-tenue">Segundos por pieza de esta matriz. {{ $borrador ? 'Vacío = sin tiempo medido.' : 'Congelados al emitir.' }}</p>
            <form wire:submit="guardarTiempos" class="space-y-2">
                @foreach ($catalogo as $clave => $p)
                    <label class="flex items-center gap-3">
                        <span class="size-2.5 rounded-full" style="background: {{ $p['color'] }}"></span>
                        <span class="flex-1 text-[13.5px]">{{ $p['nombre'] }} @if ($p['propio'] ?? false)<span class="chip chip-sula ml-1">propio</span>@endif</span>
                        @if ($borrador)
                            <input type="text" inputmode="decimal" wire:model="tiempos.{{ $clave }}" class="campo h-9 w-24 text-right font-mono" placeholder="—">
                        @else
                            <span class="w-24 text-right font-mono">{{ $n($p['segundos']) }}</span>
                        @endif
                        <span class="w-10 text-[12px] text-tenue">s/pza</span>
                    </label>
                @endforeach
                @if ($borrador)
                    <div class="flex justify-between pt-2"><a href="{{ route('procesos') }}" wire:navigate class="text-[12.5px] text-tenue hover:text-sula">Catálogo de procesos</a><button class="boton-negro h-10 px-5">Guardar tiempos</button></div>
                @endif
            </form>

            <details class="mt-5 border-t border-borde-2 pt-4">
                <summary class="cursor-pointer text-[14px] font-semibold">Parámetros de corte</summary>
                <form wire:submit="guardarParametros" class="mt-3 grid grid-cols-2 gap-3">
                    @foreach (['barra_mm' => 'Barra (mm)', 'disco_mm' => 'Disco (mm)', 'despunte_mm' => 'Despunte (mm)', 'retazo_minimo_mm' => 'Retazo mínimo (mm)', 'merma' => 'Merma lámina (%)'] as $k => $t)
                        <label><span class="etiqueta">{{ $t }}</span>
                            <input type="text" inputmode="decimal" wire:model="parametros.{{ $k }}" class="campo mt-1 w-full font-mono" @disabled(! $borrador)>
                        </label>
                    @endforeach
                    @if ($borrador)<div class="col-span-2 text-right"><button class="boton-negro h-10 px-5">Guardar parámetros</button></div>@endif
                </form>
            </details>
        </section>

        {{-- Resumen de materiales --}}
        <section class="tarjeta p-6">
            <h2 class="mb-4 text-[16px] font-semibold">Resumen de materiales</h2>
            @php $hayResumen = false; @endphp
            @foreach (\App\Matriz\ArmadorMatriz::CLASES as $clase => $titulo)
                @continue(empty($r['resumen'][$clase]))
                @php $hayResumen = true; @endphp
                <p class="mt-3 mb-1 text-[11.5px] font-semibold tracking-wider text-sula uppercase">{{ $titulo }}</p>
                <ul class="divide-y divide-borde-2 text-[13px]">
                    @foreach ($r['resumen'][$clase] as $f)
                        <li class="flex items-baseline justify-between gap-3 py-1.5">
                            <span class="min-w-0 truncate" title="{{ $f['material'] }}">{{ $f['material'] }}</span>
                            <span class="shrink-0 text-right">
                                @switch($clase)
                                    @case('TUBO') <b>{{ $f['barras'] }}</b> barras <span class="text-tenue">· {{ $f['neto_m'] }} m</span> @break
                                    @case('LAMINA') <b>{{ $f['hojas'] }}</b> hojas <span class="text-tenue">· {{ $f['m2_merma'] }} m²{{ $f['kg'] ? ' · '.$f['kg'].' kg' : '' }}</span> @break
                                    @case('TABLERO') @case('PLASTICO') <b>{{ $f['m2_merma'] }}</b> m² @break
                                    @default <b>{{ $n($f['piezas']) }}</b> pzas
                                @endswitch
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endforeach
            @unless ($hayResumen)<p class="py-8 text-center text-[13px] text-tenue">Pon cantidades a los modelos.</p>@endunless
        </section>
    </div>

    {{-- Contra inventario --}}
    @if ($inventario)
        <section id="contra-inventario" class="tarjeta mt-4 p-6">
            <h2 class="mb-4 text-[16px] font-semibold">Contra inventario <span class="text-[13px] font-normal text-tenue">· lámina y tubo</span></h2>
            <table class="w-full text-[13.5px]">
                <thead class="tabla-cabecera"><tr><th class="px-3 py-2 text-left">Material</th><th class="px-3 py-2 text-right">Pide</th><th class="px-3 py-2 text-right">En almacén</th><th class="px-3 py-2 text-right">Estado</th></tr></thead>
                <tbody>
                    @foreach ($inventario as $f)
                        @php $hay = (float) $f['contenido'] > 0 ? (int) floor((float) $f['existencia'] / (float) $f['contenido']) : 0; $faltan = max(0, $f['presentaciones'] - $hay); @endphp
                        <tr class="border-t border-borde-2">
                            <td class="px-3 py-2"><a href="{{ route('inventarios.kardex', $f['material_id']) }}" wire:navigate class="hover:text-sula">{{ $f['material'] }}</a></td>
                            <td class="cifras px-3 py-2 text-right">{{ $f['presentaciones'] }} {{ $f['presentacion'] }}</td>
                            <td class="cifras px-3 py-2 text-right">{{ $hay }} {{ $f['presentacion'] }}</td>
                            <td class="px-3 py-2 text-right">@if ($faltan)<span class="chip chip-sula">Falta comprar {{ $faltan }}</span>@else<span class="chip chip-ok">En almacén</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif

    {{-- Plan de corte --}}
    @if ($r['plan'])
        <section class="tarjeta mt-4 p-6">
            <div class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-[16px] font-semibold">Plan de corte de tubo</h2>
                <span class="flex items-center gap-4 text-[12px] text-tenue">
                    <span class="flex items-center gap-1.5"><span class="h-3 w-5 rounded bg-tinta"></span>pieza</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-5 rounded" style="background: repeating-linear-gradient(45deg,#d7141a 0 3px,#fdecec 3px 7px)"></span>retazo útil</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-5 rounded border border-borde-2 bg-white"></span>desperdicio</span>
                </span>
            </div>
            <div class="space-y-6">
                @foreach ($r['plan'] as $pl)
                    <div>
                        <p class="mb-2 text-[13.5px]"><b>{{ $pl['material'] }}</b> <span class="text-tenue">· {{ $pl['barras_nuevas'] }} barra(s) de {{ $n($pl['barra_mm']) }} mm · {{ $pl['cortes'] }} cortes{{ $pl['retazos_usados'] ? ' · '.count($pl['retazos_usados']).' retazo(s) del almacén' : '' }}</span></p>
                        <div class="space-y-1.5">
                            @foreach ($pl['barras'] as $i => $b)
                                @php $total = max(1, (float) $b['largo_mm']); @endphp
                                <div class="flex items-center gap-3">
                                    <span class="w-20 shrink-0 text-[11.5px] text-tenue">{{ $b['origen'] === 'RETAZO' ? $b['retazo_codigo'] : 'Barra '.($i + 1) }}</span>
                                    <div class="flex h-7 flex-1 overflow-hidden rounded-lg border border-borde-2 bg-white">
                                        @foreach ($b['cortes'] as $c)
                                            <div class="flex items-center justify-center overflow-hidden border-r-2 border-white bg-tinta text-[10.5px] whitespace-nowrap text-white" style="width: {{ (float) $c['largo_mm'] * 100 / $total }}%" title="{{ $c['codigo'] }} · {{ $c['largo_mm'] }} mm">{{ $n($c['largo_mm']) }}</div>
                                        @endforeach
                                        @if ($b['sobrante_tipo'] === 'RETAZO')
                                            <div class="flex items-center justify-center text-[10.5px] font-semibold text-sula" style="width: {{ (float) $b['sobrante_mm'] * 100 / $total }}%; background: repeating-linear-gradient(45deg,#fdecec 0 4px,#fff 4px 8px)">{{ $n($b['sobrante_mm']) }}</div>
                                        @endif
                                    </div>
                                    <span class="w-24 shrink-0 text-right text-[11.5px] text-tenue">sobra {{ $n($b['sobrante_mm']) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Ventanas --}}
    @if ($ventana)
        <div class="fixed inset-0 z-50 grid place-items-center bg-tinta/50 p-4" wire:keydown.escape.window="$set('ventana', null)">
            <div class="hoja w-full max-w-xl p-7 shadow-flota">
                @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif
                @switch($ventana)
                    @case('emitir')
                        <h2 class="text-[20px] font-semibold">¿Emitir la matriz?</h2>
                        <p class="mt-2 text-[14px] text-tenue">Se asigna folio MC-{{ $m->proyecto }}-NN y se congela la foto: {{ number_format($ind['muebles']) }} muebles, {{ $n($ind['piezas']) }} piezas, {{ $tp['total_horas'] }} h. Después ya no cambian cantidades ni procesos.</p>
                        @if ($ind['bloqueos'])<p class="aviso-error mt-3">Hay {{ $ind['bloqueos'] }} pieza(s) por confirmar que no dejan emitir.</p>@endif
                        <div class="mt-6 flex justify-end gap-3"><button wire:click="$set('ventana', null)" class="boton h-11 px-5">Volver</button><button wire:click="emitir" class="boton-rojo h-11 px-6">Emitir</button></div>
                        @break
                    @case('cancelar')
                        <h2 class="text-[20px] font-semibold">Cancelar la matriz</h2>
                        <label class="mt-4 block"><span class="etiqueta">Motivo</span><textarea wire:model="motivo" rows="3" class="campo mt-1 w-full"></textarea></label>
                        <div class="mt-6 flex justify-end gap-3"><button wire:click="$set('ventana', null)" class="boton h-11 px-5">Volver</button><button wire:click="cancelar" class="boton-peligro h-11 px-6">Cancelar matriz</button></div>
                        @break
                    @case('surtir')
                        <h2 class="text-[20px] font-semibold">Surtir del almacén</h2>
                        <p class="mt-1 text-[13.5px] text-tenue">Sale una salida por material con referencia {{ $m->folio }}. Si algo no alcanza, no sale nada.</p>
                        <div class="mt-4 space-y-2">
                            @forelse (\App\Matriz\FlujoMatriz::porSurtir($m) as $id => $f)
                                <label class="flex items-center gap-3 text-[13.5px]"><span class="flex-1">{{ $f['material'] }}</span>
                                    <input type="number" min="0" wire:model="surtir.{{ $id }}" class="campo h-9 w-20 text-right font-mono"><span class="w-12 text-tenue">{{ $f['presentacion'] }}</span></label>
                            @empty
                                <p class="text-[13.5px] text-tenue">No hay lámina ni tubo controlado por inventario en esta matriz.</p>
                            @endforelse
                        </div>
                        <div class="mt-6 flex justify-end gap-3"><button wire:click="$set('ventana', null)" class="boton h-11 px-5">Volver</button><button wire:click="surtirMatriz" class="boton-rojo h-11 px-6">Surtir</button></div>
                        @break
                    @case('cerrar')
                        <h2 class="text-[20px] font-semibold">Cerrar la matriz</h2>
                        <p class="mt-1 text-[13.5px] text-tenue">Marca los retazos que sí se guardaron. Entran al inventario como disponibles.</p>
                        <div class="mt-4 max-h-72 space-y-1.5 overflow-y-auto">
                            @forelse ($retazosPlan as $i => $rz)
                                <label class="flex items-center gap-3 text-[13.5px]"><input type="checkbox" wire:model="retazosCerrar.{{ $i }}">
                                    <span class="flex-1">{{ $rz['material'] }} <span class="text-tenue">· {{ $rz['origen'] }}</span></span><b class="font-mono">{{ $n($rz['largo_mm']) }} mm</b></label>
                            @empty
                                <p class="text-[13.5px] text-tenue">El plan no dejó retazos útiles.</p>
                            @endforelse
                        </div>
                        <div class="mt-6 flex justify-end gap-3"><button wire:click="$set('ventana', null)" class="boton h-11 px-5">Volver</button><button wire:click="cerrarMatriz" class="boton-rojo h-11 px-6">Cerrar matriz</button></div>
                        @break
                @endswitch
            </div>
        </div>
    @endif
</div>
