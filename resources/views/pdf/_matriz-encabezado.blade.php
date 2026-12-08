<table class="enc">
    <tr>
        <td style="width: 110px">@if ($logo)<img src="{{ $logo }}" style="height: 30px">@else<b style="color:#d7141a; font-size: 14pt">SULA</b>@endif</td>
        <td><span class="doc">DOCUMENTO DE PRODUCCIÓN</span><br><span class="titulo">{{ $titulo }}</span></td>
        <td style="width: 230px">
            <table class="cuadro">
                <tr><td>Folio</td><td class="mono"><b>{{ $folio }}</b></td></tr>
                <tr><td>Proyecto</td><td class="mono">{{ $m->proyecto }} · {{ $m->nombre }}</td></tr>
                <tr><td>Hoja</td><td>{{ $hoja }}</td></tr>
            </table>
        </td>
    </tr>
</table>
