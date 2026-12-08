{{-- Mensaje de "todavía no hay…" que dice qué hacer (v0.7 §3.1.10). El slot es el botón.
     <x-vacio texto="Todavía no hay pedidos. Sube el PDF de un pedido para empezar."> <a class="boton-rojo">Subir pedido</a> </x-vacio> --}}
@props(['texto', 'titulo' => null])
<div {{ $attributes->class('caja flex flex-col items-center gap-3 px-6 py-12 text-center') }}>
    @if ($titulo)<p class="text-lg font-semibold">{{ $titulo }}</p>@endif
    <p class="max-w-lg text-base text-texto-2">{{ $texto }}</p>
    @if (trim($slot) !== '')<div class="mt-1 flex flex-wrap justify-center gap-2.5">{{ $slot }}</div>@endif
</div>
