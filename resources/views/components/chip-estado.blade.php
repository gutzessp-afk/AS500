{{-- Uso: <x-chip-estado :estado="$c->estado" :vencida="$c->estaVencida()" /> --}}
@props(['estado', 'vencida' => false])

@php
    $estilos = [
        'BORRADOR' => 'text-tenue',
        'ENVIADA' => 'text-info',
        'APROBADA' => 'text-ok',
        'RECHAZADA' => 'text-peligro',
    ];
@endphp

<span class="chip {{ $vencida ? 'text-peligro' : ($estilos[$estado] ?? '') }}">
    <span class="size-1.5 rounded-full bg-current"></span>{{ $vencida ? 'Vencida' : ucfirst(mb_strtolower($estado)) }}
</span>
