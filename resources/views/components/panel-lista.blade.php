{{-- Panel negro (radio 30): pestañas flotando arriba al centro, lista a la izquierda y detalle a la derecha.
     Uso:
     <x-panel-lista titulo="Matrices activas" conteo="5 de 16">
         <x-slot:pestanas> <button aria-pressed="true">Todas</button> … </x-slot:pestanas>
         <x-slot:acciones> … </x-slot:acciones>
         <x-slot:lista> <button class="…">renglón</button> … </x-slot:lista>
         …detalle (normalmente <x-detalle-rojo>)…
     </x-panel-lista>
     Renglón de la lista: usa la clase "renglon-lista" y aria-current="true" en el elegido. --}}
@props(['titulo', 'conteo' => null])
<section {{ $attributes->class('relative mt-10 panel-negro px-4 pt-12 pb-4 sm:px-6 sm:pb-6') }}>
    @isset($pestanas)
        <div class="pestanas-flotantes">
            {{ $pestanas }}
        </div>
    @endisset

    <div class="grid gap-5 lg:grid-cols-[minmax(0,38%)_1fr]">
        <div class="min-w-0">
            <div class="mb-3 flex items-baseline justify-between px-2">
                <h2 class="text-[16px] font-semibold">{{ $titulo }}</h2>
                @if ($conteo)<span class="text-[13px] text-white/50">{{ $conteo }}</span>@endif
            </div>
            <div class="space-y-2.5">
                {{ $lista ?? '' }}
            </div>
        </div>
        <div class="min-w-0">
            @isset($acciones)
                <div class="mb-3 flex justify-end gap-2">{{ $acciones }}</div>
            @endisset
            {{ $slot }}
        </div>
    </div>
</section>
