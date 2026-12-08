{{-- Encabezado de las pantallas anteriores a v0.6. Por dentro dibuja lo mismo que <x-titulo>
     (título grande + botones) y conserva el plegable "¿Cómo se usa esta pantalla?".
     Uso:
     <x-encabezado area="Producción" titulo="Planos y despiece" descripcion="…">
         <x-slot:acciones> <button class="boton-primario">…</button> </x-slot:acciones>
         <x-slot:ayuda> <li>Paso 1…</li> <li>Paso 2…</li> </x-slot:ayuda>
     </x-encabezado> --}}
@props(['area' => null, 'titulo', 'descripcion' => null, 'atras' => true])

<div class="mb-7">
    <x-titulo :titulo="$titulo" :texto="$descripcion" :atras="$atras" class="mb-0">
        {{ $acciones ?? '' }}
    </x-titulo>

    {{-- "¿Cómo se usa?": plegable, para la gente que entra por primera vez --}}
    @isset($ayuda)
        <details class="group mt-3 sm:pl-[72px]">
            <summary class="inline-flex cursor-pointer list-none items-center gap-1.5 text-[13px] text-tenue select-none hover:text-sula">
                <x-icono nombre="ayuda" class="size-4" /> ¿Cómo se usa esta pantalla?
            </summary>
            <ol class="mt-3 max-w-3xl list-decimal space-y-1.5 rounded-2xl border border-borde bg-white py-3 pr-4 pl-9 text-sm text-tenue marker:font-medium marker:text-sula">{{ $ayuda }}</ol>
        </details>
    @endisset
</div>
