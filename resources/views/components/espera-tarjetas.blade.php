@props(['cuantas' => 4, 'alto' => 'h-[236px]'])
{{-- Lugar de las tarjetas mientras llegan sus datos (#[Lazy]). Sin animación: solo el contorno. --}}
<div {{ $attributes->class('grid gap-4 sm:grid-cols-2 xl:grid-cols-4') }} aria-busy="true">
    @for ($i = 0; $i < $cuantas; $i++)
        <div class="{{ $alto }} rounded-tarjeta border border-borde bg-white/60 p-5">
            <div class="h-3.5 w-1/2 rounded-full bg-hoja"></div>
            <div class="mt-6 h-9 w-1/3 rounded-xl bg-hoja"></div>
        </div>
    @endfor
</div>
