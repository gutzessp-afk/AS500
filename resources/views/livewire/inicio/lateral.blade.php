{{-- Inicio · carga de trabajo por proceso y actividad reciente (#[Lazy], se refresca cada 60 s). --}}
<div wire:poll.60s>
    <div class="mt-6 grid gap-4 xl:grid-cols-3">
        <section class="tarjeta p-6 xl:col-span-2">
            <div class="mb-4 flex items-baseline justify-between">
                <h2 class="text-[16px] font-semibold">Carga de trabajo por proceso</h2>
                <span class="text-[12.5px] text-tenue">Horas por día · según "programada para"</span>
            </div>
            @if ($carga['procesos'])
                <x-barras-apiladas :dias="$carga['dias']" :procesos="$carga['procesos']" />
            @else
                <p class="py-14 text-center text-sm text-tenue">Llega con la Matriz corte: horas de Lámina, Troquel, Doblez… por día.</p>
            @endif
        </section>

        <section class="tarjeta p-6">
            <div class="mb-3 flex items-baseline justify-between">
                <h2 class="text-[16px] font-semibold">Actividad reciente</h2>
                <a href="{{ route('journal') }}" wire:navigate class="text-[12.5px] font-medium text-tenue hover:text-sula">Ver historial</a>
            </div>
            <ul class="divide-y divide-borde-2">
                @forelse ($actividad as $a)
                    <li class="flex items-start gap-3 py-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-hoja text-tenue"><x-icono :nombre="$a['icono']" class="size-4" /></span>
                        <span class="min-w-0">
                            <span class="block text-[13.5px] leading-snug">{{ $a['texto'] }}</span>
                            <span class="block text-[12px] text-tenue">{{ $a['usuario'] }} · {{ $a['cuando']->locale('es')->diffForHumans() }}</span>
                        </span>
                    </li>
                @empty
                    <li class="py-10 text-center text-sm text-tenue">Sin movimientos todavía.</li>
                @endforelse
            </ul>
        </section>
    </div>
</div>
