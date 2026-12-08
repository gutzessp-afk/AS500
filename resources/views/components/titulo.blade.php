{{-- Título de cada pantalla (v0.7 §3.1): título de 28 px + línea de ayuda + botones a la derecha.
     <x-titulo titulo="Pedidos" texto="Sube el PDF del pedido…" :atras="route('inicio')"> <button class="boton-rojo">…</button> </x-titulo>
     :atras = URL, o true para regresar con el historial, o false para no mostrarlo. Siempre dice "Atrás" (nunca solo un icono).
     Slot opcional "subtitulo" (una línea con pastillas en lugar de texto). --}}
@props(['titulo', 'texto' => null, 'atras' => false])

<header {{ $attributes->class('mb-6 flex flex-wrap items-start gap-x-5 gap-y-4') }}>
    <div class="min-w-0 flex-1 basis-72">
        @if ($atras)
            @if (is_string($atras))
                <a href="{{ $atras }}" wire:navigate class="mb-2 inline-flex items-center gap-1.5 text-[15px] font-medium text-texto-2 hover:text-negro"><x-icono nombre="atras" class="size-4" /> Atrás</a>
            @else
                <button type="button" onclick="history.length > 1 ? history.back() : (location.href = '{{ route('inicio') }}')" class="mb-2 inline-flex items-center gap-1.5 text-[15px] font-medium text-texto-2 hover:text-negro"><x-icono nombre="atras" class="size-4" /> Atrás</button>
            @endif
        @endif
        <h1 class="titulo-pagina">{{ $titulo }}</h1>
        @isset($subtitulo)
            <div class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-base text-texto-2">{{ $subtitulo }}</div>
        @elseif ($texto)
            <p class="ayuda max-w-3xl">{{ $texto }}</p>
        @endif
    </div>
    @if (trim($slot) !== '')
        <div class="flex flex-wrap items-center gap-2.5">{{ $slot }}</div>
    @endif
</header>
