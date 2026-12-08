{{--
    Encabezado de cada hoja de los PDF de v0.7.1 (despiece y orden de producción).
    Va con position: fixed, así dompdf lo repite en todas las hojas. "Página x de y" lo escribe HojaPdf
    a la derecha, debajo de la fecha de impresión.
    Variables: $logo, $titulo, $datos (texto de la segunda línea), $d (para la franja de "Por revisar").
--}}
<div class="encabezado">
    <table>
        <tr>
            <td class="enc-logo">@if ($logo)<img src="{{ $logo }}" alt="SULA">@endif</td>
            <td class="enc-titulo">
                <div class="titulo-doc">{{ $titulo }}</div>
                <div class="enc-datos">{{ $datos }}</div>
            </td>
            <td class="enc-fecha">Impreso {{ $d['generado'] }}<br>&nbsp;</td>
        </tr>
    </table>
</div>
@if ($d['por_revisar'])
    <div class="por-revisar">POR REVISAR · no liberar a planta</div>
@endif
