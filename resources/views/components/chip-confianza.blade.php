{{-- Uso: <x-chip-confianza :valor="$material->confianza" /> --}}
@props(['valor' => null])

@php
    $estilos = ['ALTA' => 'text-ok', 'MEDIA' => 'text-alerta', 'BAJA' => 'text-peligro'];
@endphp

@if ($valor)
    <span class="chip {{ $estilos[$valor] ?? 'text-tenue' }}">{{ ucfirst(mb_strtolower($valor)) }}</span>
@else
    <span class="chip text-tenue">Sin precio</span>
@endif
