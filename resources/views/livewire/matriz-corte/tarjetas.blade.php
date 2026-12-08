{{-- Matriz corte · las 4 tarjetas grandes (#[Lazy], se refresca cada 60 s). --}}
<div wire:poll.60s>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-kpi-grande titulo="Atrasadas" icono="campana" tono-icono="sula" :valor="$atrasadas->count()" unidad="matrices"
                      :tono-cambio="$atrasadas->count() ? 'rojo' : 'verde'"
                      :cambio-texto="$atrasadas->count() ? 'Entrega vencida y sin cerrar' : 'Todo en tiempo'">
            <div class="absolute inset-x-5 bottom-5 space-y-1.5">
                @forelse ($atrasadas->take(3) as $a)
                    <a href="{{ route('matriz.editor', $a['id']) }}" wire:navigate class="flex items-center justify-between gap-2 rounded-xl bg-sula-suave px-3 py-1.5 text-[12.5px] text-sula">
                        <span class="truncate font-mono font-semibold">{{ $a['folio'] ?? $a['nombre'] }}</span>
                        <span class="shrink-0">{{ \Carbon\Carbon::parse($a['entrega'])->locale('es')->diffForHumans(null, true) }}</span>
                    </a>
                @empty
                    <p class="text-[13px] text-tenue">Ninguna matriz pasó su fecha de entrega.</p>
                @endforelse
            </div>
        </x-kpi-grande>

        <x-kpi-grande titulo="Horas de proceso este mes" icono="calendario"
                      :valor="number_format($horas['actual'], 1)" unidad="h"
                      :cambio="$horas['cambio'] !== null ? abs($horas['cambio']).'%' : null"
                      :tono-cambio="($horas['cambio'] ?? 0) >= 0 ? 'verde' : 'rojo'"
                      :cambio-texto="$horas['cambio'] !== null ? 'vs '.$horas['mes_anterior'] : 'Matrices emitidas por mes'">
            <x-barras-mes :meses="$horas['meses']" />
        </x-kpi-grande>

        <x-kpi-grande titulo="Avance de piezas" icono="reloj" tono-icono="ok" :valor="$avance['pct']" unidad="%"
                      :vacio="! $avance['producir']" tono-cambio="verde"
                      :cambio="$avance['semana'] ? $avance['semana'].' pts' : null"
                      :cambio-texto="$avance['producir'] ? 'esta semana · '.number_format($avance['hechas']).' de '.number_format($avance['producir']) : 'Sin matrices en producción'">
            <x-linea-avance :valores="$avance['dias']" />
        </x-kpi-grande>

        <x-kpi-grande titulo="Lámina y tubo en almacén" icono="inventario" :enlace="route('inventarios')"
                      :valor="number_format($almacen['hojas'])" unidad="hojas" :vacio="! $almacen['existe']"
                      :cambio-texto="number_format($almacen['barras']).' barras de tubo'.($almacen['bajo_minimo'] ? ' · '.$almacen['bajo_minimo'].' bajo mínimo' : '')">
            <div class="absolute inset-x-4 bottom-0 flex items-end gap-2">
                @forelse ($almacen['materiales'] as $mat)
                    <a href="{{ route('inventarios.kardex', $mat['id']) }}" wire:navigate @class([
                        'flex w-[30%] min-w-0 flex-col rounded-t-2xl p-2.5',
                        'h-[92px] bg-gradient-to-b from-sula-2 to-sula text-white shadow-rojo' => $mat['bajo'],
                        'h-[78px] bg-hoja' => ! $mat['bajo'],
                    ])>
                        <span class="line-clamp-2 text-[12.5px] leading-tight font-semibold">{{ $mat['nombre'] }}</span>
                        <span @class(['mt-auto text-[11.5px] leading-tight', 'text-white/90' => $mat['bajo'], 'text-tenue' => ! $mat['bajo']])>{{ $mat['texto'] }}</span>
                    </a>
                @empty
                    <p class="pb-6 text-[13px] text-tenue">Captura existencias en Inventarios.</p>
                @endforelse
            </div>
        </x-kpi-grande>
    </div>
</div>
