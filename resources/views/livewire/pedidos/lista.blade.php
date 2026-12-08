<div>
    <x-titulo titulo="Pedidos" texto="Sube el PDF del pedido y genera la orden de producción.">
        <a href="{{ route('pedidos.subir') }}" wire:navigate class="boton-rojo"><x-icono nombre="subir" class="size-5" /> Subir pedido</a>
    </x-titulo>

    @if (! $hayPedidos)
        <x-vacio texto="Todavía no hay pedidos. Sube el PDF de un pedido para empezar.">
            <a href="{{ route('pedidos.subir') }}" wire:navigate class="boton">Subir pedido</a>
        </x-vacio>
    @else
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <input type="search" wire:model.live.debounce.300ms="buscar" class="campo w-80 max-w-full" placeholder="Buscar cliente, pedido u orden…" aria-label="Buscar">
            <select wire:model.live="estado" class="campo w-52" aria-label="Estado">
                <option value="">Sin terminar</option>
                <option value="NUEVO">Nuevo</option>
                <option value="LIBERADO">En producción</option>
                <option value="ATRASADO">Atrasado</option>
                <option value="TERMINADO">Terminado</option>
                <option value="TODOS">Todos</option>
            </select>
        </div>
        @include('livewire.pedidos._tabla', ['pedidos' => $pedidos])
    @endif
</div>
