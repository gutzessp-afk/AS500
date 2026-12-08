{{-- Acciones del despiece de un modelo en la matriz BORRADOR: leer, revisar y aprobar. --}}
@php $estado = $mo['despiece_estado'] ?? 'APROBADO'; @endphp
<div class="mt-2 flex flex-wrap items-center gap-2 text-[12.5px]">
    @if (in_array($estado, ['SIN_DESPIECE', 'ERROR'], true))
        <span class="text-tenue">{{ $estado === 'ERROR' ? \Illuminate\Support\Str::limit((string) $mo['error'], 120) : 'Falta leer el despiece' }}</span>
        <button type="button" wire:click="leerPlano({{ $mo['plano_id'] }})" wire:loading.attr="disabled" wire:target="leerPlano({{ $mo['plano_id'] }})"
                class="boton h-8 px-3 text-[12.5px]"><x-icono nombre="ia" class="size-3.5" /> {{ $estado === 'ERROR' ? 'Volver a leer' : 'Leer despiece' }}</button>
    @elseif ($estado === 'LEYENDO')
        <span class="text-tenue">{{ $mo['progreso'] ?? 'En la fila…' }}</span>
    @elseif ($estado === 'SIN_APROBAR')
        <a href="{{ route('produccion.plano', $mo['plano_id']) }}" wire:navigate class="boton h-8 px-3 text-[12.5px]"><x-icono nombre="ok" class="size-3.5" /> Revisar y aprobar</a>
    @endif
</div>
