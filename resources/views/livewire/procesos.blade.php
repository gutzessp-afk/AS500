<div>
    <x-titulo titulo="Procesos y tiempos" texto="Áreas del taller y sus minutos por pieza. Con esto se calculan las horas de cada matriz y pedido." :atras="route('matrices')" />

    <div class="aviso-alerta mb-4">Cambiar un tiempo no cambia las órdenes de producción ya liberadas: esas guardan sus tiempos. Soldar se guarda pero no suma horas hasta definir su área.</div>
    @if ($mensaje)<div class="aviso-ok mb-4 flex items-center gap-2"><x-icono nombre="ok" class="size-4" />{{ $mensaje }}</div>@endif
    @if ($error)<div class="aviso-error mb-4 flex items-center gap-2"><x-icono nombre="alerta" class="size-4" />{{ $error }}</div>@endif

    <form wire:submit="guardar" class="tarjeta overflow-hidden p-0">
        <table class="w-full text-base">
            <thead class="tabla-cabecera">
                <tr>
                    <th class="px-5 py-3 text-left">Clave</th><th class="px-3 py-3 text-left">Nombre</th><th class="px-3 py-3 text-right">Minutos por pieza</th>
                    <th class="px-3 py-3 text-left">Color</th><th class="px-3 py-3 text-right">Orden</th><th class="px-5 py-3 text-center">Activo</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($filas as $id => $f)
                    <tr class="border-t border-borde-2" wire:key="proc-{{ $id }}">
                        <td class="px-5 py-2.5"><span class="flex items-center gap-2 font-mono text-sm"><span class="size-3 rounded-full" style="background: {{ $f['color'] }}"></span>{{ $f['clave'] }}</span></td>
                        <td class="px-3 py-2"><input wire:model="filas.{{ $id }}.nombre" class="campo h-9 w-full"></td>
                        <td class="px-3 py-2 text-right"><input wire:model="filas.{{ $id }}.minutos" inputmode="decimal" placeholder="sin medir" class="campo h-9 w-28 text-right font-mono"></td>
                        <td class="px-3 py-2"><input type="color" wire:model="filas.{{ $id }}.color" class="h-9 w-14 cursor-pointer rounded-lg border border-borde bg-panel"></td>
                        <td class="px-3 py-2 text-right"><input type="number" wire:model="filas.{{ $id }}.orden" class="campo h-9 w-20 text-right font-mono"></td>
                        <td class="px-5 py-2 text-center"><input type="checkbox" wire:model="filas.{{ $id }}.activo" class="size-4 accent-sula"></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="flex justify-end border-t border-borde px-5 py-4"><button class="boton-rojo h-11 px-6">Guardar cambios</button></div>
    </form>

    <form wire:submit="agregar" class="tarjeta mt-4 flex flex-wrap items-end gap-3 p-5">
        <label><span class="etiqueta">Clave</span><input wire:model="nuevaClave" class="campo mt-1 h-10 w-40 font-mono uppercase" placeholder="PINTURA"></label>
        <label class="flex-1"><span class="etiqueta">Nombre</span><input wire:model="nuevoNombre" class="campo mt-1 h-10 w-full" placeholder="Pintura"></label>
        <button class="boton h-10 px-5"><x-icono nombre="mas" class="size-4" /> Agregar proceso</button>
    </form>
</div>
