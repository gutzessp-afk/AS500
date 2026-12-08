@use('App\Support\Formato', 'F')
@php $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); @endphp
<div>
    <x-titulo :titulo="$material->descripcion" :atras="route('inventarios', ['pestana' => $fila && $fila['es_lamina'] ? 'lamina' : 'tubo'])">
        <x-slot:subtitulo><span class="font-mono">{{ $material->clave }}</span> · Kardex</x-slot:subtitulo>
    </x-titulo>

    @if ($mensaje)<div class="aviso-ok mb-4">{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4">{{ $error }}</div>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="rounded-tarjeta bg-tinta p-6 text-white shadow-flota">
            <p class="text-[13px] text-white/70">Existencia</p>
            <p class="cifras mt-2 text-[36px] leading-none font-semibold">{{ $fila ? $n($fila['existencia']) : '0' }} <span class="text-[16px] text-white/60">{{ F::unidad($material->unidad) }}</span></p>
            <p class="mt-2 text-[13px] text-white/70">{{ $fila['presentacion_texto'] ?? '' }} · {{ $fila['retazos'] ?? 0 }} retazos</p>
            @if ($fila && $fila['estado'] !== 'OK')<span class="chip chip-sula mt-3">{{ $fila['estado'] === 'AGOTADO' ? 'Agotado' : 'Bajo mínimo' }}</span>@endif
        </div>
        <form wire:submit="guardarMinimo" class="tarjeta flex flex-wrap items-end gap-3 p-6 lg:col-span-2">
            <label><span class="etiqueta">Mínimo ({{ F::unidad($material->unidad) }})</span><input wire:model="minimo" inputmode="decimal" class="campo mt-1 w-36 font-mono"></label>
            <label class="flex-1"><span class="etiqueta">Ubicación</span><input wire:model="ubicacion" class="campo mt-1 w-full" placeholder="Rack A-3"></label>
            <button class="boton-negro h-11 px-5">Guardar</button>
        </form>
    </div>

    <section class="tarjeta mt-4 overflow-hidden p-0">
        <div class="flex flex-wrap items-center gap-3 px-6 py-5">
            <h2 class="flex-1 text-[16px] font-semibold">Movimientos</h2>
            <label class="text-[13px] text-tenue">Desde <input type="date" wire:model.live="desde" class="pildora ml-1"></label>
            <label class="text-[13px] text-tenue">Hasta <input type="date" wire:model.live="hasta" class="pildora ml-1"></label>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-[13.5px]">
                <thead class="tabla-cabecera"><tr>
                    <th class="px-5 py-3 text-left">Fecha</th><th class="px-3 py-3 text-left">Tipo</th><th class="px-3 py-3 text-left">Motivo</th><th class="px-3 py-3 text-left">Referencia</th>
                    <th class="px-3 py-3 text-right">Entrada</th><th class="px-3 py-3 text-right">Salida</th><th class="px-3 py-3 text-right">Saldo</th><th class="px-3 py-3 text-left">Quién</th><th class="px-5 py-3 text-left">Nota</th>
                </tr></thead>
                <tbody>
                    @forelse ($filas as $f)
                        @php $mv = $f['mv']; $c = (float) $mv->cantidad; @endphp
                        <tr class="border-t border-borde-2">
                            <td class="px-5 py-2.5 whitespace-nowrap">{{ $mv->creado_en->locale('es')->isoFormat('D MMM YYYY HH:mm') }}</td>
                            <td class="px-3 py-2.5"><span @class(['chip', 'chip-ok' => $mv->tipo === 'ENTRADA', 'chip-sula' => $mv->tipo === 'SALIDA', 'chip-gris' => $mv->tipo === 'AJUSTE'])>{{ ucfirst(mb_strtolower($mv->tipo)) }}</span></td>
                            <td class="px-3 py-2.5">{{ ucfirst(mb_strtolower(str_replace('_', ' ', $mv->motivo))) }}</td>
                            <td class="px-3 py-2.5">@if ($mv->matriz)<a href="{{ route('matriz.editor', $mv->matriz_id) }}" wire:navigate class="font-mono text-sula hover:underline">{{ $mv->matriz->folio }}</a>@else{{ $mv->referencia ?? '—' }}@endif</td>
                            <td class="cifras px-3 py-2.5 text-right">{{ $c > 0 ? $n($c) : '' }}</td>
                            <td class="cifras px-3 py-2.5 text-right">{{ $c < 0 ? $n(-$c) : '' }}</td>
                            <td class="cifras px-3 py-2.5 text-right font-semibold">{{ $n($f['saldo']) }}</td>
                            <td class="px-3 py-2.5">{{ $mv->registrado_por }}</td>
                            <td class="px-5 py-2.5 text-tenue">{{ $mv->nota }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-5 py-12 text-center text-tenue">Sin movimientos todavía.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
