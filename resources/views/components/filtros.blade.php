{{-- Fila de filtros en píldoras. Uso:
     <x-filtros :activos="2">
         <select class="pildora" wire:model.live="cliente">…</select>
         …
     </x-filtros> --}}
@props(['activos' => 0])
<div {{ $attributes->class('flex flex-wrap items-center gap-2.5') }}>
    <p class="mr-1 flex items-center gap-2 text-[15px] font-semibold text-tinta">
        Filtros activos
        <span @class(['grid size-6 place-items-center rounded-full text-[11px] font-semibold', 'bg-tinta text-white' => $activos, 'bg-borde text-tenue' => ! $activos])>{{ $activos }}</span>
    </p>
    {{ $slot }}
</div>
