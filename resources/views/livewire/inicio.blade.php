@php
    use App\Matriz\CalculoMatriz;
    $hora = (int) now()->format('G');
    $saludo = $hora < 12 ? 'Buenos días' : ($hora < 19 ? 'Buenas tardes' : 'Buenas noches');
@endphp

<div wire:poll.60s>
    <x-titulo :titulo="$saludo.', '.ucfirst(config('sula.usuario'))" texto="Esto es lo que hay que hacer hoy.">
        <a href="{{ route('pedidos.subir') }}" wire:navigate class="boton-rojo"><x-icono nombre="subir" class="size-5" /> Subir pedido</a>
    </x-titulo>

    {{-- Tres números que importan; cada tarjeta lleva a su lista ya filtrada --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <a href="{{ route('pedidos', ['estado' => 'LIBERADO']) }}" wire:navigate class="caja block p-5 hover:border-texto-2/40">
            <p class="text-base font-medium text-texto-2">Pedidos en producción</p>
            <p class="cifras mt-2 text-4xl font-semibold">{{ $numeros['produccion'] }}</p>
            <p @class(['mt-2 text-base', 'font-semibold text-rojo' => $numeros['atrasados'] > 0, 'text-texto-2' => ! $numeros['atrasados']])>
                {{ $numeros['atrasados'] ? ($numeros['atrasados'] === 1 ? '1 atrasado' : $numeros['atrasados'].' atrasados') : 'Ninguno atrasado' }}
            </p>
        </a>
        <a href="{{ route('pedidos', ['estado' => 'LIBERADO']) }}" wire:navigate class="caja block p-5 hover:border-texto-2/40">
            <p class="text-base font-medium text-texto-2">Horas de trabajo pendientes</p>
            <p class="cifras mt-2 text-4xl font-semibold">{{ CalculoMatriz::horas($numeros['horas']) }}</p>
            <p class="mt-2 text-base text-texto-2">≈ {{ $numeros['turnos'] }} turnos de {{ config('sula.horas_por_turno') }} h</p>
        </a>
        <a href="{{ route('matrices', ['estado' => 'revisar']) }}" wire:navigate class="caja block p-5 hover:border-texto-2/40">
            <p class="text-base font-medium text-texto-2">Matrices por revisar</p>
            <p class="cifras mt-2 text-4xl font-semibold">{{ $numeros['por_revisar'] }}</p>
            <p class="mt-2 text-base font-medium">Ver →</p>
        </a>
    </div>

    {{-- Pedidos sin terminar --}}
    <section class="mt-8">
        <div class="mb-3 flex flex-wrap items-center gap-3">
            <h2 class="mr-auto text-xl font-semibold">Pedidos</h2>
            <input type="search" wire:model.live.debounce.300ms="buscar" class="campo w-72 max-w-full" placeholder="Buscar cliente o pedido…" aria-label="Buscar cliente o pedido">
            <select wire:model.live="estado" class="campo w-48" aria-label="Estado">
                <option value="">Todos sin terminar</option>
                <option value="NUEVO">Nuevo</option>
                <option value="LIBERADO">En producción</option>
                <option value="ATRASADO">Atrasado</option>
            </select>
        </div>

        @if (! $hayPedidos)
            <x-vacio texto="Todavía no hay pedidos. Sube el PDF de un pedido para empezar.">
                <a href="{{ route('pedidos.subir') }}" wire:navigate class="boton">Subir pedido</a>
            </x-vacio>
        @else
            @include('livewire.pedidos._tabla', ['pedidos' => $pedidos])
        @endif
    </section>
</div>
