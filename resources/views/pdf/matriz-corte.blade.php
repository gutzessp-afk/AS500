{{-- Matriz de corte en PDF (dompdf): todo con tablas, DejaVu Sans, colores SULA. --}}
@php
    $n = fn ($v) => $v === null || $v === '' ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $cat = $r['procesos'];
    $tp = $r['tiempos'];
    $ind = $r['indicadores'];
    $ficha = $r['ficha'];
    $folio = $m->folio ?? 'BORRADOR';
    $modelos = collect($r['arbol'])->where('cantidad', '>', 0);
    // Borrador con despieces sin aprobar: marca de agua más fuerte (no sirve para producir)
    $sinAprobar = $borrador && (($ind['sin_aprobar'] ?? 0) > 0);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Matriz de corte {{ $folio }}</title>
<style>
    @page { margin: 12mm 10mm 15mm 10mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.4pt; color: #1d1d1b; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; }
    table { border-collapse: collapse; width: 100%; }
    .enc td { vertical-align: middle; }
    .enc { border-bottom: 2px solid #1d1d1b; margin-bottom: 6px; }
    .doc { color: #d7141a; font-size: 7pt; font-weight: bold; letter-spacing: 1px; }
    .titulo { font-size: 15pt; font-weight: bold; }
    .cuadro td { border: 1px solid #e2e2de; padding: 2px 6px; font-size: 7pt; }
    .ficha td { padding: 3px 6px; background: #f0f0ed; border: 2px solid #fff; }
    .ficha .et { color: #6b6b66; font-size: 6.4pt; display: block; }
    .producir { background: #1d1d1b !important; color: #fff; font-weight: bold; font-size: 10pt; text-align: center; }
    .t th { background: #1d1d1b; color: #fff; font-size: 6.6pt; padding: 3px 3px; text-align: left; }
    .t td { border-bottom: 1px solid #e2e2de; padding: 2px 3px; }
    .t .der { text-align: right; }
    .t .cen { text-align: center; }
    .t .mueble td { background: #fdecec; font-weight: bold; color: #d7141a; padding-top: 4px; }
    .t .sub td { background: #f0f0ed; font-weight: bold; font-size: 6.8pt; }
    .t .pie1 td { background: #f0f0ed; font-weight: bold; }
    .t .pie2 td { background: #1d1d1b; color: #fff; font-weight: bold; }
    .clase td { background: #fff; color: #d7141a; font-weight: bold; padding-top: 6px; border-bottom: 1px solid #d7141a; }
    .x { font-weight: bold; }
    .caja { display: inline-block; width: 10px; height: 10px; border: 1px solid #6b6b66; }
    .linea { display: inline-block; width: 50px; border-bottom: 1px solid #6b6b66; }
    .kpi td { background: #f0f0ed; border: 3px solid #fff; padding: 5px 8px; }
    .kpi .v { font-size: 13pt; font-weight: bold; display: block; }
    .barra { height: 11px; border: 1px solid #e2e2de; }
    .barra td { padding: 0; font-size: 5.6pt; color: #fff; text-align: center; overflow: hidden; }
    .firmas td { padding-top: 26px; text-align: center; font-size: 6.8pt; color: #6b6b66; }
    .firmas span { display: block; border-top: 1px solid #1d1d1b; margin: 0 14px; padding-top: 2px; }
    .salto { page-break-before: always; }
    .pie { position: fixed; bottom: -9mm; left: 0; font-size: 6.8pt; color: #6b6b66; }
    .agua { position: fixed; top: 38%; left: 18%; font-size: 90pt; color: #ececea; transform: rotate(-20deg); z-index: -1; font-weight: bold; }
    .agua-larga { top: 40%; left: 6%; font-size: 58pt; color: #f3d3d4; }
</style>
</head>
<body>
@if ($sinAprobar)
    <div class="agua agua-larga">BORRADOR · SIN APROBAR</div>
@elseif ($borrador)
    <div class="agua">BORRADOR</div>
@endif
<div class="pie">SULA · AS500 · Matriz corte · {{ $borrador ? 'Borrador generado '.$generado : 'Emitida '.$emitida }}</div>

@php
    $encabezado = function (string $titulo, string $hoja) use ($logo, $folio, $m, $ficha) {
        return view('pdf._matriz-encabezado', compact('titulo', 'hoja', 'logo', 'folio', 'm', 'ficha'))->render();
    };
@endphp

{{-- ===== Hoja 1 · Matriz y tiempos (árbol) ===== --}}
{!! $encabezado('Matriz de corte · procesos', 'Matriz y tiempos') !!}
@include('pdf._matriz-ficha')

<table class="t">
    <thead>
        <tr>
            <th style="width: 62px">Código</th><th>Descripción</th><th>Material</th><th class="der">Largo</th><th class="der">Ancho</th>
            <th class="der">Cant.</th><th class="der">Total</th>
            @foreach ($cat as $p)<th class="der">T.P. {{ $p['nombre'] }}<br><span style="color:#ef3b41">{{ $p['segundos'] ? $n($p['segundos']).' s' : '—' }}</span></th>@endforeach
            <th class="der">Total s</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($modelos as $mo)
            <tr class="mueble"><td class="mono">{{ $mo['clave'] }}</td><td colspan="5">{{ $mo['descripcion'] }}</td><td class="der">{{ $mo['cantidad'] }}</td><td colspan="{{ count($cat) + 1 }}">muebles · {{ $n($mo['piezas_total']) }} piezas</td></tr>
            @foreach ($mo['subensambles'] as $s)
                <tr class="sub"><td class="mono">{{ $s['codigo'] }}</td><td colspan="4">{{ $s['nombre'] }}</td><td class="der">{{ $s['por_unidad'] }}</td><td class="der">{{ $s['total'] }}</td><td colspan="{{ count($cat) + 1 }}"></td></tr>
                @foreach ($s['piezas'] as $p)
                    <tr>
                        <td class="mono">{{ $p['codigo'] }}</td>
                        <td>&nbsp;&nbsp;{{ $p['descripcion'] }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($p['material_texto'] ?: $p['material'], 30) }}</td>
                        <td class="der">{{ $p['largo_mm'] == 0 ? '—' : $p['largo_mm'] }}</td>
                        <td class="der">{{ $p['ancho_mm'] == 0 ? '—' : $p['ancho_mm'] }}</td>
                        <td class="der">{{ $p['por_unidad'] }}</td>
                        <td class="der"><b>{{ $n($p['total']) }}</b></td>
                        @foreach ($cat as $clave => $c)
                            <td class="der">@if (isset($p['procesos'][$clave])){{ $p['procesos'][$clave]['segundos'] !== null ? $n($p['procesos'][$clave]['segundos']) : 'X' }}@endif</td>
                        @endforeach
                        <td class="der">{{ (float) $p['total_segundos'] ? $n($p['total_segundos']) : '' }}</td>
                    </tr>
                @endforeach
            @endforeach
        @endforeach
        <tr class="pie1"><td colspan="6">Total en segundos</td><td class="der">{{ $n($ind['piezas']) }}</td>
            @foreach ($tp['por_proceso'] as $t)<td class="der">{{ $t['segundos'] !== null ? $n($t['segundos']) : $n($t['piezas']).' pz' }}</td>@endforeach
            <td class="der">{{ $n($tp['total_segundos']) }}</td></tr>
        <tr class="pie2"><td colspan="7">TIEMPO DE FABRICACIÓN (horas)</td>
            @foreach ($tp['por_proceso'] as $t)<td class="der">{{ $t['horas'] !== null ? $t['horas'].' h' : '—' }}</td>@endforeach
            <td class="der">{{ $tp['total_horas'] }} h</td></tr>
    </tbody>
</table>

{{-- ===== Hoja 2 · Matriz de corte por material ===== --}}
<div class="salto"></div>
{!! $encabezado('Matriz de corte por material', 'Corte') !!}
@include('pdf._matriz-ficha')
<table class="t">
    <thead>
        <tr><th>Código</th><th>Pieza</th><th>Subensamble</th><th class="der">Por mueble</th><th class="der">A producir</th><th class="der">Largo</th><th class="der">Ancho</th><th>Esp.</th><th>Especificaciones de corte</th><th>Ruta</th><th class="cen">Hechas</th><th class="cen">Fecha</th></tr>
    </thead>
    <tbody>
        @forelse ($r['grupos'] as $g)
            <tr class="clase"><td colspan="12">{{ $g['material'] }}{{ $g['leyenda'] ? ' ('.$g['leyenda'].')' : '' }} · {{ $n($g['piezas_total']) }} piezas{{ $g['areas'] ? ' · '.implode(', ', $g['areas']) : '' }}</td></tr>
            @foreach ($g['filas'] as $f)
                <tr>
                    <td class="mono">{{ $f['codigo'] }}</td><td>{{ $f['descripcion'] }}</td><td>{{ \Illuminate\Support\Str::limit($f['subensamble'], 22) }}</td>
                    <td class="der">{{ $f['por_mueble'] }}</td><td class="der"><b>{{ $n($f['total']) }}</b></td>
                    <td class="der">{{ $f['largo_mm'] == 0 ? '—' : $f['largo_mm'] }}</td><td class="der">{{ $f['ancho_mm'] == 0 ? '—' : $f['ancho_mm'] }}</td>
                    <td>{{ $f['espesor'] }}</td><td>{{ \Illuminate\Support\Str::limit($f['especificaciones'], 50) }}</td><td>{{ \Illuminate\Support\Str::limit($f['ruta'], 34) }}</td>
                    <td class="cen"><span class="caja"></span></td><td class="cen"><span class="linea"></span></td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="12" class="cen">Sin piezas a cortar.</td></tr>
        @endforelse
    </tbody>
</table>

{{-- ===== Última hoja · Plan de corte y resumen ===== --}}
<div class="salto"></div>
{!! $encabezado('Plan de corte y resumen de materiales', 'Plan') !!}
<table class="kpi" style="margin-bottom: 8px">
    <tr>
        <td><span class="et">Piezas</span><span class="v">{{ $n($ind['piezas']) }}</span></td>
        <td><span class="et">Barras de tubo</span><span class="v">{{ $ind['barras'] }}</span></td>
        <td><span class="et">Lámina con merma</span><span class="v">{{ $ind['m2_lamina'] }} m²</span></td>
        <td><span class="et">Lámina</span><span class="v">{{ $ind['kg_lamina'] }} kg</span></td>
        <td><span class="et">Por confirmar</span><span class="v" style="color:#d7141a">{{ $ind['por_confirmar'] }}</span></td>
    </tr>
</table>
<table>
    <tr>
        <td style="width: 58%; vertical-align: top; padding-right: 10px">
            <b>Plan de corte de tubo</b> <span style="color:#6b6b66">· negro: pieza · rojo: retazo útil · blanco: desperdicio</span>
            @forelse ($r['plan'] as $pl)
                <p style="margin: 6px 0 2px"><b>{{ $pl['material'] }}</b> · {{ $pl['barras_nuevas'] }} barras de {{ $n($pl['barra_mm']) }} mm · {{ $pl['cortes'] }} cortes</p>
                @foreach ($pl['barras'] as $i => $b)
                    @php $tot = max(1, (float) $b['largo_mm']); @endphp
                    <table style="margin-bottom: 2px"><tr>
                        <td style="width: 48px; font-size: 6pt; color:#6b6b66">{{ $b['origen'] === 'RETAZO' ? $b['retazo_codigo'] : 'Barra '.($i + 1) }}</td>
                        <td><table class="barra"><tr>
                            @foreach ($b['cortes'] as $c)<td style="width: {{ round((float) $c['largo_mm'] * 100 / $tot, 2) }}%; background:#1d1d1b; border-right: 1px solid #fff">{{ $n($c['largo_mm']) }}</td>@endforeach
                            @if ((float) $b['sobrante_mm'] > 0)<td style="width: {{ round((float) $b['sobrante_mm'] * 100 / $tot, 2) }}%; background: {{ $b['sobrante_tipo'] === 'RETAZO' ? '#f8c9cb' : '#fff' }}; color:#d7141a">{{ $b['sobrante_tipo'] === 'RETAZO' ? $n($b['sobrante_mm']) : '' }}</td>@endif
                        </tr></table></td>
                    </tr></table>
                @endforeach
            @empty
                <p style="color:#6b6b66">Sin tubo en esta matriz.</p>
            @endforelse
        </td>
        <td style="vertical-align: top">
            <table class="t">
                <thead><tr><th>Material</th><th class="der">Cantidad</th><th class="der">Detalle</th></tr></thead>
                <tbody>
                    @foreach (\App\Matriz\ArmadorMatriz::CLASES as $clase => $titulo)
                        @continue(empty($r['resumen'][$clase]))
                        <tr class="clase"><td colspan="3">{{ $titulo }}</td></tr>
                        @foreach ($r['resumen'][$clase] as $x)
                            <tr>
                                <td>{{ \Illuminate\Support\Str::limit($x['material'], 38) }}</td>
                                @switch($clase)
                                    @case('TUBO')<td class="der"><b>{{ $x['barras'] }}</b> barras</td><td class="der">{{ $x['neto_m'] }} m</td>@break
                                    @case('LAMINA')<td class="der"><b>{{ $x['hojas'] }}</b> hojas</td><td class="der">{{ $x['m2_merma'] }} m²{{ $x['kg'] ? ' · '.$x['kg'].' kg' : '' }}</td>@break
                                    @case('TABLERO') @case('PLASTICO')<td class="der"><b>{{ $x['m2_merma'] }}</b> m²</td><td class="der">con merma</td>@break
                                    @default<td class="der"><b>{{ $n($x['piezas']) }}</b> pzas</td><td></td>
                                @endswitch
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="clase"><td colspan="3">Acabado</td></tr>
                    <tr><td colspan="3" style="color:#6b6b66">Se calcula en Costos</td></tr>
                </tbody>
            </table>
        </td>
    </tr>
</table>
<table class="firmas">
    <tr>
        <td><span>Elaboró · Ingeniería</span></td><td><span>Revisó · Producción</span></td><td><span>Surtió · Almacén</span></td><td><span>Recibió · Corte</span></td>
    </tr>
</table>
</body>
</html>
