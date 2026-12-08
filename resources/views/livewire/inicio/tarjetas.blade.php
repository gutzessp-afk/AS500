{{-- Inicio · las 4 tarjetas grandes. Llega después de la página (#[Lazy]) y se refresca sola cada 60 s. --}}
<div wire:poll.60s>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- Planos con despiece --}}
        <x-kpi-grande titulo="Planos con despiece" icono="carpeta" tono-icono="sula" :enlace="route('produccion')"
                      :valor="number_format($planos['aprobados'])" :unidad="'/ '.number_format($planos['activos'])"
                      :cambio="$planos['semana'] ? $planos['semana'].' esta semana' : null"
                      :cambio-texto="number_format($planos['con_despiece']).' con despiece · '.number_format($planos['revision']).' en revisión'">
            <x-ilus-gondola :nivel="$planos['activos'] ? max(0.15, $planos['con_despiece'] / $planos['activos']) : 0" etiqueta="aprobados" />
        </x-kpi-grande>

        {{-- Horas de proceso este mes --}}
        <x-kpi-grande titulo="Horas de proceso este mes" icono="calendario" :enlace="Route::has('matriz') ? route('matriz') : null"
                      :valor="number_format($horas['actual'], 1)" unidad="h" :vacio="! $hayMatrices"
                      :cambio="$horas['cambio'] !== null ? abs($horas['cambio']).'%' : null"
                      :cambio-texto="$horas['cambio'] !== null ? 'vs '.$horas['mes_anterior'] : ($hayMatrices ? 'Matrices emitidas por mes' : 'Llega con la Matriz corte')">
            <x-barras-mes :meses="$horas['meses']" />
        </x-kpi-grande>

        {{-- Avance de piezas --}}
        <x-kpi-grande titulo="Avance de piezas" icono="reloj" tono-icono="ok" :valor="$avance['pct']" unidad="%"
                      :vacio="! $avance['producir']" tono-cambio="verde"
                      :cambio="$avance['semana'] ? $avance['semana'].' pts' : null"
                      :cambio-texto="$avance['producir'] ? 'esta semana · '.number_format($avance['hechas']).' de '.number_format($avance['producir']) : 'Sin matrices en producción'">
            <x-linea-avance :valores="$avance['dias']" />
        </x-kpi-grande>

        {{-- Lámina y tubo en almacén --}}
        <x-kpi-grande titulo="Lámina y tubo en almacén" icono="flecha" :enlace="Route::has('inventarios') ? route('inventarios') : null"
                      :valor="number_format($almacen['hojas'])" unidad="hojas" :vacio="! $almacen['existe']"
                      :cambio-texto="$almacen['existe'] ? number_format($almacen['barras']).' barras de tubo' : 'Llega con Inventarios'">
            <x-slot:junto>
                @if ($almacen['bajo_minimo'])
                    <span class="ml-3 inline-block -translate-y-1.5 rounded-full border border-sula-borde bg-sula-suave px-3 py-1 align-middle text-[12px] font-medium tracking-normal text-sula">{{ $almacen['bajo_minimo'] }} bajo mínimo</span>
                @endif
            </x-slot:junto>
            <div class="absolute inset-x-4 bottom-0 flex items-end gap-2">
                @forelse ($almacen['materiales'] as $mat)
                    <a href="{{ route('inventarios.kardex', $mat['id']) }}" wire:navigate @class([
                        'flex w-[27%] min-w-0 flex-col rounded-t-2xl p-2.5',
                        'h-[96px] bg-gradient-to-b from-sula-2 to-sula text-white shadow-rojo' => $mat['bajo'],
                        'h-[80px] bg-hoja' => ! $mat['bajo'],
                    ])>
                        <span class="line-clamp-2 text-[12.5px] leading-tight font-semibold">{{ $mat['nombre'] }}</span>
                        <span @class(['mt-auto text-[11.5px] leading-tight', 'text-white/90' => $mat['bajo'], 'text-tenue' => ! $mat['bajo']])>{{ $mat['texto'] }}</span>
                    </a>
                @empty
                    <p class="pb-6 text-[13px] text-tenue">{{ $almacen['existe'] ? 'Captura existencias en Inventarios.' : 'Aquí verás la lámina y el tubo cerca del mínimo.' }}</p>
                @endforelse
                @if ($almacen['existe'])
                    <a href="{{ route('inventarios', ['estado' => 'bajo']) }}" wire:navigate class="boton-negro mb-5 ml-auto h-11 shrink-0 px-4">Pedir material</a>
                @endif
            </div>
        </x-kpi-grande>
    </div>
</div>
