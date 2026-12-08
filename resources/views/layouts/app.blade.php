<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · ' : '' }}SULA · AS500</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php
    // v0.7 §3.4: solo 4 módulos, cada uno con icono + palabra. [ruta, nombre, icono, patrón de rutas activas]
    $modulos = [
        ['inicio', 'Inicio', 'inicio', 'inicio'],
        ['produccion', 'Planos', 'carpeta', 'produccion*'],
        ['matrices', 'Matrices de corte', 'corte', 'matrices*'],
        ['pedidos', 'Pedidos', 'lista', 'pedidos*'],
    ];
    $activo = fn (string $patron) => request()->routeIs($patron);
    $usuario = (string) config('sula.usuario');
    $ia = \App\Support\Tablero::iaDelMes();
@endphp

<div class="min-h-screen pb-24 md:pb-0"
     x-data="{ buscar: false, usuario: false }"
     x-on:keydown.window.prevent.ctrl.k="buscar = true; $nextTick(() => $refs.q.focus())"
     x-on:keydown.window.prevent.meta.k="buscar = true; $nextTick(() => $refs.q.focus())"
     x-on:keydown.window.escape="buscar = false; usuario = false">

    {{-- ---------- Barra superior blanca ---------- --}}
    <header class="sticky top-0 z-30 border-b border-borde bg-white">
        <div class="mx-auto flex h-16 max-w-[1440px] items-center gap-4 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('inicio') }}" wire:navigate class="flex shrink-0 items-center gap-3" aria-label="SULA AS500 · Inicio">
                <img src="{{ asset('img/logo-sula.png') }}" alt="SULA" class="h-6 w-auto">
                <span class="hidden border-l border-borde pl-3 text-base font-semibold sm:inline">AS500</span>
            </a>

            {{-- Pestañas (tablet y escritorio) --}}
            <nav class="ml-4 hidden items-center md:flex" aria-label="Módulos">
                @foreach ($modulos as [$ruta, $nombre, $icono, $patron])
                    <a href="{{ route($ruta) }}" wire:navigate class="pestana-menu" @if ($activo($patron)) aria-current="page" @endif>
                        <x-icono :nombre="$icono" class="size-5" /> {{ $nombre }}
                    </a>
                @endforeach
            </nav>

            <div class="ml-auto flex items-center gap-2">
                <button type="button" class="boton" x-on:click="buscar = true; $nextTick(() => $refs.q.focus())">
                    <x-icono nombre="buscar" class="size-5" /> <span>Buscar</span>
                </button>

                {{-- Menú del usuario: Ajustes, IA este mes --}}
                <div class="relative">
                    <button type="button" class="boton" x-on:click="usuario = ! usuario" x-bind:aria-expanded="usuario">
                        <span class="max-w-28 truncate">{{ ucfirst($usuario) }}</span> <span aria-hidden="true">▾</span>
                    </button>
                    <div class="absolute top-13 right-0 z-40 w-80 rounded-caja border border-borde bg-white p-2 shadow-flota" x-show="usuario" x-on:click.outside="usuario = false" x-transition x-cloak>
                        <p class="px-3 pt-2 pb-1 text-sm font-semibold text-texto-2">Ajustes</p>
                        @if (Route::has('procesos'))
                            <a href="{{ route('procesos') }}" wire:navigate class="block rounded-lg px-3 py-2.5 text-base hover:bg-fondo">Procesos y tiempos</a>
                        @endif
                        <a href="{{ route('journal') }}" wire:navigate class="block rounded-lg px-3 py-2.5 text-base hover:bg-fondo">Historial de cambios</a>

                        <div class="mt-2 rounded-lg bg-fondo p-3">
                            <p class="text-sm font-semibold text-texto-2">IA este mes (Groq)</p>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-center">
                                <div><dt class="text-sm text-texto-2">Llamadas</dt><dd class="cifras text-lg font-semibold">{{ $ia['llamadas'] }}</dd></div>
                                <div><dt class="text-sm text-texto-2">Fallaron</dt><dd @class(['cifras text-lg font-semibold', 'text-rojo' => $ia['fallidas'] > 0])>{{ $ia['fallidas'] }}</dd></div>
                                <div><dt class="text-sm text-texto-2">Sin IA</dt><dd class="cifras text-lg font-semibold">{{ $ia['sin_ia'] }}</dd></div>
                            </dl>
                            <p class="mt-2 text-sm text-texto-2">"Sin IA" = planos que se leyeron solo con el lector, sin gastar IA.</p>
                        </div>
                        <p class="px-3 pt-2 pb-1 text-sm text-texto-2">AS500 · versión {{ config('sula.version') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </header>

    {{-- ---------- Contenido ---------- --}}
    <main class="mx-auto max-w-[1440px] px-4 pt-6 pb-12 sm:px-6 lg:px-8 lg:pt-8">
        @if (session('aviso'))
            <div class="aviso-alerta mb-5">{{ session('aviso') }}</div>
        @endif
        {{ $slot }}
    </main>

    {{-- ---------- Celular: las 4 pestañas en una barra fija abajo ---------- --}}
    <nav class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-4 border-t border-borde bg-white md:hidden" aria-label="Módulos">
        @foreach ($modulos as [$ruta, $nombre, $icono, $patron])
            <a href="{{ route($ruta) }}" wire:navigate @class([
                'flex flex-col items-center gap-1 px-1 py-2.5 text-center text-sm font-medium leading-tight',
                'text-rojo' => $activo($patron),
                'text-texto-2' => ! $activo($patron),
            ]) @if ($activo($patron)) aria-current="page" @endif>
                <x-icono :nombre="$icono" class="size-6" /> {{ $nombre }}
            </a>
        @endforeach
    </nav>

    {{-- ---------- Buscar (botón Buscar o Ctrl+K): planos, matrices y pedidos ---------- --}}
    <div class="fixed inset-0 z-50 flex items-start justify-center bg-negro/40 p-4 pt-[12vh]" x-show="buscar" x-transition.opacity x-cloak>
        <form action="{{ route('buscar') }}" method="GET" class="w-full max-w-xl rounded-caja bg-white p-4 shadow-flota" x-on:click.outside="buscar = false">
            <label for="buscar-q" class="etiqueta">Buscar plano, matriz o pedido</label>
            <div class="flex gap-2">
                <input id="buscar-q" name="q" x-ref="q" class="campo" placeholder="Clave, nombre o número de pedido (ej. 2-1-0072)" autocomplete="off">
                <button class="boton-rojo">Buscar</button>
            </div>
            <p class="pt-2 text-sm text-texto-2">Enter para buscar · Esc para cerrar</p>
        </form>
    </div>
</div>
</body>
</html>
