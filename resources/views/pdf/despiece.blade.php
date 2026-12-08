@php
    use App\Matriz\CalculoMatriz;
    use App\Matriz\Salidas\DespieceExcel;
    $areas = $d['areas'];
    $nCols = 8 + count($columnas);   // descripción, material, cant, total, largo, ancho, pág, áreas, min
    $datos = trim(($d['clave'] ?? '').' '.$d['modelo'])
        .' · Cliente '.($d['cliente'] ?: '—')
        .($d['tipo'] === 'matriz' ? ' · versión '.$d['version'] : ' · Pedido '.($d['pedido'] ?: '—').($d['orden'] ? ' · '.$d['orden'] : ''))
        .' · '.DespieceExcel::muebles($d['muebles']);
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
    table.piezas { width: 100%; border-collapse: collapse; font-size: 8pt; }
    table.piezas thead { display: table-header-group; }
    table.piezas tr { page-break-inside: avoid; }
    table.piezas th { background: #17171a; color: #fff; font-weight: bold; padding: 1.5mm 1mm; border: 0.5px solid #17171a; text-align: center; }
    table.piezas th.izq { text-align: left; }
    table.piezas td { border: 0.5px solid #d4d4d8; padding: 1.2mm 1mm; vertical-align: top; }
    .modelo td { background: #fdecec; color: #d7141a; font-weight: bold; font-size: 9pt; }
    .sub { page-break-after: avoid; }
    .sub td { background: #ececee; font-weight: bold; }
    .notas { color: #6b6b66; margin-top: 0.6mm; }
    .num { text-align: center; white-space: nowrap; }
    .gris { color: #8a8a85; }
    .resumen { border-collapse: collapse; margin-top: 5mm; font-size: 9pt; page-break-inside: avoid; }
    .resumen th, .resumen td { border: 0.5px solid #d4d4d8; padding: 1.5mm 3mm; text-align: center; }
    .resumen th { background: #17171a; color: #fff; }
    .resumen td.izq, .resumen th.izq { text-align: left; }
    .resumen .total { background: #d7141a; color: #fff; font-weight: bold; }
    .avisos { margin-top: 4mm; font-size: 9pt; page-break-inside: avoid; }
    .avisos li { margin-bottom: 1mm; }
</style>
</head>
<body>
@include('pdf._encabezado', ['titulo' => 'DESPIECE COMPLETO', 'datos' => $datos])

<table class="piezas">
    <thead>
    <tr>
        <th class="izq" style="width: 26%">Descripción / notas</th>
        <th class="izq" style="width: 15%">Material</th>
        <th>Cant</th><th>Total</th><th>Largo</th><th>Ancho</th><th>Pág</th>
        @foreach ($columnas as $c)<th>{{ $areas[$c]['nombre'] }}{{ $areas[$c]['suma'] ? '' : ' *' }}</th>@endforeach
        <th>Min</th>
    </tr>
    </thead>
    <tbody>
    @foreach ($d['modelos'] as $m)
        @if (count($d['modelos']) > 1)
            <tr class="modelo"><td colspan="{{ $nCols + 1 }}">{{ $m['clave'] }} · {{ $m['modelo'] }} · {{ DespieceExcel::muebles($m['cantidad']) }} · {{ $m['piezas'] }} piezas · {{ CalculoMatriz::horas($m['horas']) }}</td></tr>
        @endif
        @foreach ($m['grupos'] as $g)
            <tr class="sub"><td colspan="{{ $nCols + 1 }}">{{ $g['nombre'] }} · ×{{ $g['por_mueble'] }} por mueble{{ $g['pagina'] ? ' · pág. '.$g['pagina'] : '' }}</td></tr>
            @foreach ($g['filas'] as $p)
                <tr>
                    <td><b>{{ $p['descripcion'] }}</b>
                        @if ($p['notas'] !== '' || $p['sin_area'])<div class="notas">{{ $p['notas'] }}{{ $p['notas'] !== '' && $p['sin_area'] ? ' · ' : '' }}{{ $p['sin_area'] ? 'No pasa por áreas' : '' }}</div>@endif
                    </td>
                    <td>{{ $p['material'] }}</td>
                    <td class="num">{{ $p['cantidad'] ?? '' }}</td>
                    <td class="num"><b>{{ $p['total'] }}</b></td>
                    <td class="num">{{ $p['largo'] }}</td>
                    <td class="num">{{ $p['ancho'] }}</td>
                    <td class="num">{{ $p['pagina'] }}</td>
                    @foreach ($columnas as $c)<td class="num">{{ $p['areas'][$c] }}</td>@endforeach
                    <td class="num">{{ $p['minutos'] > 0 ? $p['minutos'] : '' }}</td>
                </tr>
            @endforeach
        @endforeach
    @endforeach
    </tbody>
</table>

<table class="resumen">
    <tr>
        <th class="izq">RESUMEN POR ÁREA</th>
        @foreach ($columnas as $c)<th>{{ $areas[$c]['nombre'] }}{{ $areas[$c]['suma'] ? '' : ' *' }}</th>@endforeach
        <th>TOTAL</th>
    </tr>
    <tr>
        <td class="izq">Piezas</td>
        @foreach ($columnas as $c)<td>{{ $d['por_area'][$c]['piezas'] }}</td>@endforeach
        <td><b>{{ $d['piezas'] }}</b></td>
    </tr>
    <tr>
        <td class="izq">Horas</td>
        @foreach ($columnas as $c)<td>{{ $d['por_area'][$c]['suma'] ? CalculoMatriz::horas($d['por_area'][$c]['horas']) : '—' }}</td>@endforeach
        <td class="total">{{ CalculoMatriz::horas($d['horas']) }} · {{ $d['turnos'] }} turnos ({{ CalculoMatriz::horas($d['horas_por_turno']) }})</td>
    </tr>
</table>

@if ($d['avisos'])
    <div class="avisos"><b>Avisos:</b>
        <ul>@foreach ($d['avisos'] as $a)<li>{{ $a }}</li>@endforeach</ul>
    </div>
@endif
</body>
</html>
