<table class="ficha" style="margin-bottom: 6px">
    <tr>
        <td><span class="et">Cliente</span>{{ $ficha['cliente'] ?? '—' }}</td>
        <td><span class="et">Modelos</span>{{ $ficha['modelos_con_cantidad'] }} de {{ $ficha['modelos_total'] }}</td>
        <td><span class="et">Acabado</span>{{ $ficha['acabado'] ?? '—' }}</td>
        <td><span class="et">Pedido</span>{{ $ficha['pedido'] ?? '—' }}</td>
        <td><span class="et">Entrega</span>{{ $ficha['entrega'] ? \App\Support\Formato::fecha($ficha['entrega']) : '—' }}</td>
        <td><span class="et">Tiempo de proceso</span>{{ $r['tiempos']['total_horas'] }} h</td>
        <td class="producir" style="width: 130px">A producir<br>{{ number_format($ficha['muebles']) }} muebles</td>
    </tr>
</table>
