{{--
    v0.7.1 §2: botón con menú para bajar un documento en Excel o PDF.
    Se abre con clic (no al pasar el mouse, así funciona en tablet). Excel se descarga; PDF se abre en otra pestaña.
    Al elegir, el botón dice "Generando…" y se desactiva unos segundos para que no le den doble clic.
    (Las descargas son enlaces normales, no acciones de Livewire: por eso esto va con Alpine y no con wire:loading.)

    Uso: <x-menu-descarga etiqueta="Descargar despiece (ingeniería)" icono="excel" :excel="$url1" :pdf="$url2" :rojo="false" />
--}}
@props(['etiqueta', 'excel', 'pdf', 'icono' => 'descargar', 'rojo' => false, 'textoPdf' => 'PDF (abre para imprimir)'])
<div class="relative" x-data="{ abierto: false, generando: false, elegir() { this.abierto = false; this.generando = true; setTimeout(() => this.generando = false, 4000) } }"
     x-on:click.outside="abierto = false" x-on:keydown.escape.window="abierto = false">
    <button type="button" @class(['boton-rojo' => $rojo, 'boton' => ! $rojo]) x-on:click="abierto = ! abierto" x-bind:disabled="generando"
            aria-haspopup="menu" x-bind:aria-expanded="abierto">
        <x-icono :nombre="$icono" class="size-5" />
        <span x-show="! generando">{{ $etiqueta }}</span>
        <span x-show="generando" x-cloak>Generando…</span>
        <span aria-hidden="true">▾</span>
    </button>
    <div x-show="abierto" x-cloak x-transition.opacity.duration.100ms role="menu"
         class="absolute left-0 z-30 mt-1.5 min-w-64 overflow-hidden rounded-caja border border-borde bg-white py-1 shadow-lg">
        <a href="{{ $excel }}" role="menuitem" x-on:click="elegir()" class="flex items-center gap-3 px-4 py-3 text-base hover:bg-fondo">
            <x-icono nombre="excel" class="size-5 text-verde" /> Excel (.xlsx)
        </a>
        <a href="{{ $pdf }}" role="menuitem" target="_blank" rel="noopener" x-on:click="elegir()" class="flex items-center gap-3 px-4 py-3 text-base hover:bg-fondo">
            <x-icono nombre="pdf" class="size-5 text-rojo" /> {{ $textoPdf }}
        </a>
    </div>
</div>
