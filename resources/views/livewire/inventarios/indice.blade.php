{{-- Inventarios de lámina y tubo --}}
@use('App\Support\Formato', 'F')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div>
    <x-titulo titulo="Inventarios" texto="Lámina y tubo: existencias por suma de movimientos, mínimos y retazos reusables." :atras="false">
        <a href="{{ route('inventarios', ['estado' => 'bajo']) }}" wire:navigate class="boton h-13 px-6 text-[15px]"><x-icono nombre="alerta" class="size-5" /> Bajo mínimo</a>
    </x-titulo>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-kpi icono="capas" titulo="Lámina" :valor="number_format($kpi['hojas'])" unidad="hojas" />
        <x-kpi icono="corte" titulo="Tubo" :valor="number_format($kpi['barras'])" unidad="barras" />
        <x-kpi icono="alerta" titulo="Bajo mínimo" :valor="$kpi['bajo']" :tono="$kpi['bajo'] ? 'peligro' : 'tenue'" detalle="materiales agotados o abajo del mínimo" />
        <x-kpi icono="caja" titulo="Retazos disponibles" :valor="$kpi['retazos']" detalle="el plan de corte los usa primero" />
    </div>

    @if ($mensaje)<div class="aviso-ok mt-5 flex items-center gap-2"><x-icono nombre="ok" class="size-4" />{{ $mensaje }}</div>@endif

    <section class="tarjeta mt-6 overflow-hidden p-0">
        <div class="flex flex-wrap items-center gap-3 px-6 py-5">
            <div class="flex flex-wrap gap-2">
                @foreach (['lamina' => 'Lámina', 'tubo' => 'Tubo', 'retazos' => 'Retazos', 'hoy' => 'Movimientos de hoy'] as $k => $t)
                    <button type="button" wire:click="verPestana('{{ $k }}')" aria-pressed="{{ $pestana === $k ? 'true' : 'false' }}"
                            @class(['pildora h-10 px-5', 'border-sula bg-sula text-white shadow-rojo' => $pestana === $k])>{{ $t }}</button>
                @endforeach
            </div>
            @if (in_array($pestana, ['lamina', 'tubo'], true))
                <label class="pildora ml-auto flex min-w-64 items-center gap-2">
                    <x-icono nombre="buscar" class="size-4 text-tenue" />
                    <input type="search" wire:model.live.debounce.300ms="buscar" placeholder="Clave, calibre o medida" class="w-full bg-transparent outline-none">
                </label>
                <button type="button" wire:click="$set('estado', '{{ $estado === 'bajo' ? '' : 'bajo' }}')" @class(['pildora', 'border-sula text-sula' => $estado === 'bajo'])>Solo bajo mínimo</button>
            @elseif ($pestana === 'retazos')
                <button type="button" wire:click="abrir('retazo')" class="boton-negro ml-auto h-10 px-5"><x-icono nombre="mas" class="size-4" /> Nuevo retazo</button>
            @endif
        </div>

        <div class="overflow-x-auto">
            @if (in_array($pestana, ['lamina', 'tubo'], true))
                <table class="w-full min-w-[1000px] text-[13.5px]">
                    <thead class="tabla-cabecera"><tr>
                        <th class="px-5 py-3 text-left">Clave</th><th class="px-3 py-3 text-left">Material</th><th class="px-3 py-3 text-right">Existencia</th>
                        <th class="px-3 py-3 text-right">Mínimo</th><th class="px-3 py-3 text-left">Ubicación</th><th class="px-3 py-3 text-right">Retazos</th>
                        <th class="px-3 py-3 text-left">Estado</th><th class="px-3 py-3 text-left">Último mov.</th><th class="px-5 py-3 text-right"></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($filas as $f)
                            <tr class="border-t border-borde-2 hover:bg-hoja/40" wire:key="ex-{{ $f['material_id'] }}">
                                <td class="px-5 py-2.5 font-mono text-[12.5px]">{{ $f['clave'] }}</td>
                                <td class="px-3 py-2.5">{{ $f['descripcion'] }}</td>
                                <td class="cifras px-3 py-2.5 text-right"><b>{{ $n($f['existencia']) }} {{ F::unidad($f['unidad']) }}</b> <span class="text-tenue">· {{ $f['presentacion_texto'] }}</span></td>
                                <td class="cifras px-3 py-2.5 text-right">{{ $n($f['minimo']) }}</td>
                                <td class="px-3 py-2.5">{{ $f['ubicacion'] ?? '—' }}</td>
                                <td class="cifras px-3 py-2.5 text-right">{{ $f['retazos'] ?: '—' }}</td>
                                <td class="px-3 py-2.5">
                                    @switch($f['estado'])
                                        @case('AGOTADO')<span class="chip chip-sula">Agotado</span>@break
                                        @case('BAJO')<span class="chip chip-alerta">Bajo mínimo{{ $f['falta_presentaciones'] ? ' · faltan '.$f['falta_presentaciones'] : '' }}</span>@break
                                        @default<span class="chip chip-ok">OK</span>
                                    @endswitch
                                </td>
                                <td class="px-3 py-2.5 text-tenue">{{ $f['ultimo_movimiento']?->locale('es')->diffForHumans() ?? '—' }}</td>
                                <td class="px-5 py-2 text-right whitespace-nowrap">
                                    <button type="button" wire:click="abrir('entrada', {{ $f['material_id'] }})" class="pildora h-8 text-[12.5px]">Entrada</button>
                                    <button type="button" wire:click="abrir('salida', {{ $f['material_id'] }})" class="pildora h-8 text-[12.5px]">Salida</button>
                                    <button type="button" wire:click="abrir('ajuste', {{ $f['material_id'] }})" class="pildora h-8 text-[12.5px]">Ajuste</button>
                                    <a href="{{ route('inventarios.kardex', $f['material_id']) }}" wire:navigate class="pildora h-8 text-[12.5px]">Kardex</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-5 py-12 text-center text-tenue">No hay materiales con este filtro. Inventarios toma la lámina y el tubo activos del catálogo de Materiales.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @elseif ($pestana === 'retazos')
                <table class="w-full min-w-[900px] text-[13.5px]">
                    <thead class="tabla-cabecera"><tr>
                        <th class="px-5 py-3 text-left">Código</th><th class="px-3 py-3 text-left">Material</th><th class="px-3 py-3 text-right">Largo</th><th class="px-3 py-3 text-right">Ancho</th>
                        <th class="px-3 py-3 text-left">Ubicación</th><th class="px-3 py-3 text-left">Salió de</th><th class="px-3 py-3 text-left">Estado</th><th class="px-5 py-3"></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($retazos as $rz)
                            <tr class="border-t border-borde-2" wire:key="rz-{{ $rz->id }}">
                                <td class="px-5 py-2.5 font-mono">{{ $rz->codigo }}</td>
                                <td class="px-3 py-2.5">{{ $rz->material->descripcion }}</td>
                                <td class="cifras px-3 py-2.5 text-right">{{ $n($rz->largo_mm) }} mm</td>
                                <td class="cifras px-3 py-2.5 text-right">{{ $rz->ancho_mm ? $n($rz->ancho_mm).' mm' : '—' }}</td>
                                <td class="px-3 py-2.5">{{ $rz->ubicacion ?? '—' }}</td>
                                <td class="px-3 py-2.5">@if ($rz->matrizOrigen)<a href="{{ route('matriz.editor', $rz->matriz_origen_id) }}" wire:navigate class="font-mono text-sula hover:underline">{{ $rz->matrizOrigen->folio }}</a>@else — @endif</td>
                                <td class="px-3 py-2.5"><span @class(['chip', 'chip-ok' => $rz->estado === 'DISPONIBLE', 'chip-alerta' => $rz->estado === 'APARTADO'])>{{ ucfirst(mb_strtolower($rz->estado)) }}</span></td>
                                <td class="px-5 py-2 text-right">@if ($rz->estado === 'DISPONIBLE')<button type="button" wire:click="abrir('desechar', null, {{ $rz->id }})" class="pildora h-8 text-[12.5px]">Desechar</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-5 py-12 text-center text-tenue">Sin retazos. Se crean al cerrar una matriz o con "Nuevo retazo".</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @else
                <table class="w-full min-w-[900px] text-[13.5px]">
                    <thead class="tabla-cabecera"><tr><th class="px-5 py-3 text-left">Hora</th><th class="px-3 py-3 text-left">Material</th><th class="px-3 py-3 text-left">Tipo</th><th class="px-3 py-3 text-left">Motivo</th><th class="px-3 py-3 text-right">Cantidad</th><th class="px-3 py-3 text-left">Referencia</th><th class="px-5 py-3 text-left">Quién</th></tr></thead>
                    <tbody>
                        @forelse ($hoy as $mv)
                            <tr class="border-t border-borde-2">
                                <td class="px-5 py-2.5">{{ $mv->creado_en->format('H:i') }}</td>
                                <td class="px-3 py-2.5"><a href="{{ route('inventarios.kardex', $mv->material_id) }}" wire:navigate class="hover:text-sula">{{ $mv->material->descripcion }}</a></td>
                                <td class="px-3 py-2.5"><span @class(['chip', 'chip-ok' => $mv->tipo === 'ENTRADA', 'chip-sula' => $mv->tipo === 'SALIDA', 'chip-gris' => $mv->tipo === 'AJUSTE'])>{{ ucfirst(mb_strtolower($mv->tipo)) }}</span></td>
                                <td class="px-3 py-2.5">{{ ucfirst(mb_strtolower(str_replace('_', ' ', $mv->motivo))) }}</td>
                                <td class="cifras px-3 py-2.5 text-right">{{ $n($mv->cantidad) }} {{ F::unidad($mv->material->unidad) }}</td>
                                <td class="px-3 py-2.5">{{ $mv->referencia ?? '—' }}</td>
                                <td class="px-5 py-2.5">{{ $mv->registrado_por }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-12 text-center text-tenue">Hoy no hay movimientos.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            @endif
        </div>
    </section>

    {{-- Ventanas --}}
    @if ($ventana)
        <div class="fixed inset-0 z-50 grid place-items-center bg-tinta/50 p-4" wire:keydown.escape.window="cerrar">
            <form wire:submit="guardar" class="hoja w-full max-w-lg p-7 shadow-flota">
                <div class="mb-4 flex items-start justify-between">
                    <h2 class="text-[20px] font-semibold">{{ ['entrada' => 'Entrada', 'salida' => 'Salida', 'ajuste' => 'Ajuste por conteo físico', 'retazo' => 'Nuevo retazo', 'desechar' => 'Desechar retazo'][$ventana] }}</h2>
                    <button type="button" wire:click="cerrar" class="boton-redondo size-9"><x-icono nombre="cerrar" class="size-4" /></button>
                </div>
                @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif

                @if (in_array($ventana, ['entrada', 'salida', 'ajuste', 'retazo'], true))
                    <label class="block"><span class="etiqueta">Material</span>
                        <select wire:model.live="materialId" class="campo mt-1 w-full">
                            <option value="">Elige…</option>
                            @foreach ($materiales as $m)<option value="{{ $m['material_id'] }}">{{ $m['clave'] }} · {{ $m['descripcion'] }}</option>@endforeach
                        </select>
                    </label>
                    @if ($mat)<p class="mt-1 text-[12.5px] text-tenue">Hay {{ $mat['existencia_texto'] }}{{ (float) $mat['contenido'] ? ' · 1 '.($mat['es_lamina'] ? 'hoja' : 'barra').' = '.$n($mat['contenido']).' '.F::unidad($mat['unidad']) : '' }}</p>@endif
                @endif

                @if (in_array($ventana, ['entrada', 'salida', 'ajuste'], true))
                    <div class="mt-3 flex items-end gap-3">
                        <label class="flex-1"><span class="etiqueta">{{ $ventana === 'ajuste' ? 'Conteo físico' : 'Cantidad' }}</span>
                            <input wire:model.live.debounce.300ms="cantidad" inputmode="decimal" class="campo mt-1 w-full font-mono" autofocus></label>
                        <select wire:model.live="enPresentaciones" class="campo h-11">
                            <option value="1">{{ $mat && $mat['es_lamina'] ? 'hojas' : 'barras' }}</option>
                            <option value="0">{{ $mat ? F::unidad($mat['unidad']) : 'unidad' }}</option>
                        </select>
                    </div>
                    @if ($previa && $mat)
                        <p class="mt-2 text-[13px]">
                            @if ($ventana === 'ajuste')
                                Sistema: <b>{{ $n($mat['existencia']) }}</b> · Conteo: <b>{{ $n($previa['unidad']) }}</b> · Diferencia: <b @class(['text-sula' => (float) $previa['diferencia'] < 0, 'text-ok' => (float) $previa['diferencia'] > 0])>{{ (float) $previa['diferencia'] > 0 ? '+' : '' }}{{ $n($previa['diferencia']) }}</b> {{ F::unidad($mat['unidad']) }}
                            @else
                                = <b>{{ $n($previa['unidad']) }} {{ F::unidad($mat['unidad']) }}</b>
                            @endif
                        </p>
                    @endif
                    @if ($ventana !== 'ajuste')
                        <div class="mt-3 grid grid-cols-2 gap-3">
                            <label><span class="etiqueta">Motivo</span>
                                <select wire:model="motivo" class="campo mt-1 w-full">
                                    @foreach ($ventana === 'entrada' ? \App\Inventario\FlujoInventario::MOTIVOS_ENTRADA : array_diff_key(\App\Inventario\FlujoInventario::MOTIVOS_SALIDA, ['SURTIDO_MATRIZ' => 1]) as $k => $t)<option value="{{ $k }}">{{ $t }}</option>@endforeach
                                </select></label>
                            <label><span class="etiqueta">Referencia</span><input wire:model="referencia" class="campo mt-1 w-full" placeholder="OC, factura…"></label>
                        </div>
                    @endif
                @endif

                @if ($ventana === 'retazo')
                    <div class="mt-3 grid grid-cols-3 gap-3">
                        <label><span class="etiqueta">Largo mm</span><input wire:model="largo" inputmode="decimal" class="campo mt-1 w-full font-mono"></label>
                        <label><span class="etiqueta">Ancho mm</span><input wire:model="ancho" inputmode="decimal" class="campo mt-1 w-full font-mono" placeholder="{{ $mat && ! $mat['es_lamina'] ? 'tubo: vacío' : '' }}"></label>
                        <label><span class="etiqueta">Ubicación</span><input wire:model="ubicacion" class="campo mt-1 w-full"></label>
                    </div>
                @endif

                <label class="mt-3 block"><span class="etiqueta">Nota{{ in_array($ventana, ['ajuste', 'desechar'], true) ? ' (obligatoria)' : '' }}</span><textarea wire:model="nota" rows="2" class="campo mt-1 w-full"></textarea></label>

                <div class="mt-6 flex justify-end gap-3">
                    <button type="button" wire:click="cerrar" class="boton h-11 px-5">Cancelar</button>
                    <button class="boton-rojo h-11 px-6" wire:loading.attr="disabled">Guardar</button>
                </div>
            </form>
        </div>
    @endif
</div>
