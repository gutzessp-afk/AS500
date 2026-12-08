{{-- Tabla de pedidos (Inicio y Pedidos). En celular cada renglón es una tarjeta. --}}
@php use App\Matriz\CalculoMatriz; use App\Support\Fechas; @endphp
<div class="caja overflow-hidden">
    <table class="tabla tabla-tarjetas">
        <thead>
        <tr><th>Cliente</th><th>Pedido</th><th>Entrega</th><th>Partidas</th><th>Horas</th><th>Estado</th><th><span class="sr-only">Ver</span></th></tr>
        </thead>
        <tbody>
        @forelse ($pedidos as $p)
            @php $atrasado = $p->atrasado(); @endphp
            <tr wire:key="pedido-{{ $p->id }}">
                <td data-titulo="Cliente">
                    <span>
                        <span class="block font-semibold">{{ $p->cliente ?: '—' }}</span>
                        @if ($p->referencia)<span class="block text-sm text-texto-2">{{ $p->referencia }}</span>@endif
                    </span>
                </td>
                <td data-titulo="Pedido" class="font-mono">{{ $p->numero }}</td>
                <td data-titulo="Entrega" @class(['font-semibold text-rojo' => $atrasado])>{{ Fechas::entrega($p->entrega, $p->estado === 'TERMINADO') }}</td>
                <td data-titulo="Partidas" class="cifras">{{ $p->partidas_count }}</td>
                <td data-titulo="Horas" class="cifras">{{ $p->estado === 'NUEVO' ? '—' : CalculoMatriz::horas((float) $p->horas) }}</td>
                <td data-titulo="Estado"><x-estado :valor="$p->estadoVisible()" /></td>
                <td class="text-right"><a href="{{ route('pedidos.detalle', $p) }}" wire:navigate class="boton">Ver →</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="py-8 text-center text-texto-2">No hay pedidos con estos filtros.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@if ($pedidos->hasPages())
    <div class="mt-4">{{ $pedidos->links() }}</div>
@endif
