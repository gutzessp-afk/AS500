{{-- Pastilla de estado en español simple (v0.7 §3.3). Ninguna vista escribe el nombre técnico.
     <x-estado :valor="$pedido->estadoVisible()" /> --}}
@props(['valor'])
<span {{ $attributes->class(['pastilla', \App\Support\Estado::clases($valor)]) }}>{{ \App\Support\Estado::etiqueta($valor) }}</span>
