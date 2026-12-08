@php
    use App\Matriz\CalculoMatriz;
    use App\Matriz\Salidas\DespieceExcel;
    use App\Support\Fechas;
    $areas = $d['areas'];
    $nCols = 8 + count($columnas);
    $entrega = $d['entrega'] ? Fechas::corta(\Carbon\CarbonImmutable::parse($d['entrega'])) : null;
    $datos = trim(($d['clave'] ?? '').' '.$d['modelo']).($d['tipo'] === 'matriz' ? ' · versión '.$d['version'] : '')
        .' · '.DespieceExcel::muebles($d['muebles']).' · '.$d['piezas'].' piezas · '.CalculoMatriz::horas($d['horas']);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>{{ $d['archivo'] }}</title>
<style>
    @page { margin: 27mm 10mm 10mm 10mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10pt; color: #17171a; }
    .encabezado { position: fixed; top: -17mm; left: 0; right: 0; height: 15mm; }
    .encabezado table { width: 100%; border-collapse: collapse; }
    .enc-logo { width: 34mm; vertical-align: middle; }
    .enc-logo img { height: 9mm; }
    .enc-titulo { vertical-align: middle; }
    .titulo-doc { color: #d7141a; font-size: 14pt; font-weight: bold; }
    .enc-datos { font-size: 10pt; margin-top: 1mm; }
    .enc-fecha { width: 48mm; text-align: right; font-size: 8pt; color: #6b6b66; vertical-align: top; }
    .por-revisar { background: #fdf3d4; border: 1px solid #e0b43a; color: #7a5300; font-weight: bold; font-size: 10pt; text-align: center; padding: 2mm; margin-bottom: 3mm; }
    .franja { background: #d7141a; color: #fff; font-size: 13pt; font-weight: bold; padding: 2mm 3mm; }
    table.datos { width: 100%; border-collapse: collapse; margin-bottom: 3mm; font-size: 10pt; }
    table.datos td { border: 0.5px solid #d4d4d8; padding: 2mm 3mm; }
    table.datos .rotulo { font-size: 8pt; color: #6b6b66; display: block; }
    .linea { display: inline-block; width: 45mm; border-bottom: 0.8px solid #17171a; height: 4mm; }
    table.piezas { width: 100%; border-collapse: collapse; font-size: 8pt; }
    table.piezas thead { display: table-header-group; }
    table.piezas tr { page-break-inside: avoid; }
    table.piezas th { background: #17171a; color: #fff; font-weight: bold; padding: 1.5mm 0.6mm; border: 0.5px solid #17171a; text-align: center; }
    table.piezas th.izq { text-align: left; }
    table.piezas td { border: 0.5px solid #c9c9cf; padding: 1mm; height: 9mm; vertical-align: middle; }
    table.piezas tr.sub { page-break-after: avoid; }
    table.piezas tr.sub td { background: #ececee; font-weight: bold; height: 6mm; }
    table.piezas tr.modelo td { background: #fdecec; color: #d7141a; font-weight: bold; font-size: 9pt; height: 6mm; }
    .num { text-align: center; white-space: nowrap; }
    /* Los anchos de arriba son sin relleno: dompdf suma el padding encima. Las áreas llevan menos relleno. */
    table.piezas th.area, table.piezas td.area { padding-left: 0.3mm; padding-right: 0.3mm; }
    .cuadro { width: 4mm; height: 4mm; border: 1.2px solid #17171a; margin: 0 auto; }
    .no { color: #a1a1a6; text-align: center; }
    .gris { color: #8a8a85; }
    .final { margin-top: 5mm; page-break-inside: avoid; }
    .resumen { border-collapse: collapse; font-size: 9pt; }
    .resumen th, .resumen td { border: 0.5px solid #d4d4d8; padding: 1.5mm 3mm; text-align: center; }
    .resumen th { background: #17171a; color: #fff; }
    .resumen .izq { text-align: left; }
    .resumen .total { background: #d7141a; color: #fff; font-weight: bold; }
    .instruccion { margin-top: 4mm; font-size: 10pt; font-weight: bold; }
    table.firmas { width: 100%; margin-top: 16mm; border-collapse: separate; border-spacing: 8mm 0; }
    table.firmas td { width: 25%; text-align: center; border-top: 0.8px solid #17171a; padding-top: 1.5mm; font-size: 9pt; }
</style>
</head>
<body>
@include('pdf._encabezado', ['titulo' => 'ORDEN DE PRODUCCIÓN', 'datos' => $datos])

<div class="franja">ORDEN DE PRODUCCIÓN</div>
<table class="datos">
    <tr>
        <td><span class="rotulo">CLIENTE</span>{{ $d['cliente'] ?: '—' }}</td>
        <td><span class="rotulo">PEDIDO</span>{{ $d['pedido'] ?: '—' }}{{ $d['referencia'] ? ' · '.$d['referencia'] : '' }}</td>
        <td><span class="rotulo">Nº DE ORDEN</span><b>{{ $d['orden'] ?: '—' }}</b></td>
        <td><span class="rotulo">ENTREGA</span>@if ($entrega){{ $entrega }}@else<span class="linea"></span>@endif</td>
    </tr>
</table>

<table class="piezas">
    <thead>
    <tr>
        <th class="izq" style="width: 9mm">Modelo</th>
        <th class="izq" style="width: 34mm">Descripción</th>
        <th class="izq" style="width: 27mm">Material</th>
        <th style="width: 6mm">Pág.</th><th style="width: 10mm">Largo</th><th style="width: 12mm">Ancho</th>
        <th style="width: 50mm">Notas (por encargado de área)</th>
        <th style="width: 9mm">Cant.<br>total</th>
        @foreach ($columnas as $c)<th class="area" style="width: 12mm">{{ $areas[$c]['nombre'] }}</th>@endforeach
    </tr>
    </thead>
    <tbody>
    @foreach ($d['modelos'] as $m)
        @if (count($d['modelos']) > 1)
            <tr class="modelo"><td colspan="{{ $nCols }}">{{ $m['clave'] }} · {{ $m['modelo'] }} · {{ DespieceExcel::muebles($m['cantidad']) }}</td></tr>
        @endif
        @foreach ($m['grupos'] as $g)
            <tr class="sub"><td colspan="{{ $nCols }}">{{ $g['nombre'] }} · ×{{ $g['por_mueble'] }} por mueble</td></tr>
            @foreach ($g['filas'] as $p)
                <tr>
                    <td class="num">{{ DespieceExcel::corto($m['clave']) }}</td>
                    <td>{{ $p['descripcion'] }}</td>
                    <td>{{ $p['material'] }}</td>
                    <td class="num">{{ $p['pagina'] }}</td>
                    <td class="num">{{ $p['largo'] }}</td>
                    <td class="num">{{ $p['ancho'] }}</td>
                    <td class="gris">{{ $p['sin_area'] ? 'No pasa por áreas' : '' }}</td>
                    <td class="num"><b>{{ $p['total'] }}</b></td>
                    @foreach ($columnas as $c)
                        @if ($p['pasa'][$c])<td class="area"><div class="cuadro"></div></td>@else<td class="area no">—</td>@endif
                    @endforeach
                </tr>
            @endforeach
        @endforeach
    @endforeach
    </tbody>
</table>

<div class="final">
    <table class="resumen">
        <tr>
            <th class="izq">POR ÁREA</th>
            @foreach ($columnas as $c)<th>{{ $areas[$c]['nombre'] }}{{ $areas[$c]['suma'] ? '' : ' *' }}</th>@endforeach
            <th>TOTAL</th>
        </tr>
        <tr>
            <td class="izq">PIEZAS POR ÁREA</td>
            @foreach ($columnas as $c)<td>{{ $d['por_area'][$c]['piezas'] }}</td>@endforeach
            <td><b>{{ $d['piezas'] }}</b></td>
        </tr>
        <tr>
            <td class="izq">HORAS ESTIMADAS POR ÁREA</td>
            @foreach ($columnas as $c)<td>{{ $d['por_area'][$c]['suma'] ? CalculoMatriz::horas($d['por_area'][$c]['horas']) : '—' }}</td>@endforeach
            <td class="total">{{ CalculoMatriz::horas($d['horas']) }} · {{ $d['turnos'] }} turnos</td>
        </tr>
    </table>
    <p class="instruccion">Palomea el cuadro cuando el área termine la pieza.</p>
    <table class="firmas">
        <tr><td>Elaboró · Ingeniería</td><td>Autorizó · Planeación</td><td>Recibió · Encargado de área</td><td>Fecha de terminado</td></tr>
    </table>
</div>
</body>
</html>
