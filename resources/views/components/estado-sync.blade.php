@props(['estado' => []])
{{-- Estado de "Actualizar desde Drive" (SincronizarPlanosJob). Mientras corre, la pantalla se refresca cada 5 s. --}}
@php
    $e = $estado['estado'] ?? null;
    $hace = isset($estado['desde']) ? \Illuminate\Support\Carbon::parse($estado['desde']) : null;
    $reciente = $hace && $hace->diffInMinutes(now()) < 15;
@endphp
@if (in_array($e, ['EN_COLA', 'CORRIENDO'], true))
    <div wire:poll.5s {{ $attributes->class('aviso-ok flex items-center gap-2') }}>
        <x-icono nombre="sincronizar" class="size-4" />
        <span>{{ $estado['mensaje'] }}</span>
        @if ($e === 'EN_COLA')<span class="text-xs text-tenue">(si no avanza, revisa que esté prendido ./iniciar.sh)</span>@endif
    </div>
@elseif ($reciente && $e === 'LISTO')
    <div {{ $attributes->class('aviso-ok flex items-center gap-2') }}><x-icono nombre="ok" class="size-4" />{{ $estado['mensaje'] }}</div>
@elseif ($reciente && $e === 'ERROR')
    <div {{ $attributes->class('aviso-error flex items-center gap-2') }}><x-icono nombre="alerta" class="size-4" />{{ $estado['mensaje'] }}</div>
@endif
