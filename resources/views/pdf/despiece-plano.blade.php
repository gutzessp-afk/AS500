{{--
    PDF del despiece de producción (lo dibuja dompdf).
    dompdf entiende HTML + CSS "clásico": tablas, colores, bordes, border-radius, imágenes.
    NO entiende flex, grid ni Tailwind: aquí todo se acomoda con tablas y el CSS va en este archivo.

    Hojas:
      1. Portada: datos del plano y del pedido, miniatura, QR, indicadores, ruta de producción.
      2. Árbol de ensamble: mueble → subensambles → componentes (numerados 1, 1.1, 1.2…).
      3. Despiece detallado por subensamble: medidas L × A × E, área, peso, pintura, hoja del plano, ruta.
      4. Componentes comprados (herraje, tornillería, empaque).
      5. Material a comprar (neto, con merma, presentaciones, kg).
      6. Una hoja por área (Láser, Doblez, Tubo…) con casillas para el operador.
      7. Hoja de Ensamble (por subensamble) y firmas.

    Variables (las arma DespiecePdfController + ReporteDespiece):
      $plano, $info, $subs, $comprados, $materiales, $areas, $totales, $leyenda, $qr, $url_plano, $miniatura, $generado, $usuario
--}}
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Despiece {{ $plano->clave }}</title>
<style>
    @page { margin: 17mm 10mm 14mm 10mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.6pt; color: #1d1d1b; margin: 0; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; }
    .tenue { color: #6b6b66; }
    .rojo { color: #c7303d; }
    .verde { color: #12875a; }
    .turq { color: #d7141a; }
    .derecha { text-align: right; }
    .centro { text-align: center; }
    .mono { font-family: 'DejaVu Sans Mono', monospace; }
    .b { font-weight: bold; }
    .salto { page-break-before: always; }
    .junto { page-break-inside: avoid; }
    .chico { font-size: 6.2pt; color: #6b6b66; }

    /* ---------- Encabezado y pie (todas las hojas) ---------- */
    .cabeza { position: fixed; top: -12mm; left: 0; right: 0; height: 8mm; border-bottom: 0.6pt solid #e2e2de; }
    .cabeza td { vertical-align: middle; font-size: 6.8pt; color: #6b6b66; }
    .cabeza .sello { background: #1d1d1b; color: #fff; font-weight: bold; font-size: 7pt; border-radius: 1.2mm; padding: 0.6mm 2mm; }
    .cabeza .clv { color: #1d1d1b; font-weight: bold; font-size: 8pt; }
    .pie { position: fixed; bottom: -9mm; left: 0; right: 0; height: 6mm; font-size: 6.4pt; color: #6b6b66;
           border-top: 0.6pt solid #e2e2de; padding-top: 1.4mm; }

    /* ---------- Portada ---------- */
    .hero td { background: #1d1d1b; color: #fff; vertical-align: middle; }
    .hero .izq { padding: 5mm 6mm; border-radius: 3mm 0 0 3mm; }
    .hero .der { padding: 3mm 4mm; border-radius: 0 3mm 3mm 0; width: 30mm; }
    .hero .ceja { font-size: 6.8pt; letter-spacing: 1.6pt; color: #ef8a8d; font-weight: bold; }
    .hero .clave { font-size: 24pt; font-weight: bold; letter-spacing: 0.5pt; margin-top: 1mm; }
    .hero .mueble { font-size: 11pt; color: #e2e2de; margin-top: 0.5mm; }
    .hero .qr { background: #fff; border-radius: 2mm; padding: 1.5mm; text-align: center; }
    .hero .qr img { width: 22mm; height: 22mm; }
    .hero .qr div { font-size: 5.4pt; color: #6b6b66; margin-top: 0.6mm; }
    .estado { margin-top: 2.5mm; border-radius: 2mm; padding: 2mm 3.5mm; font-size: 7.6pt; }
    .estado.ok { background: #e7f5ee; color: #0e6d49; border: 0.6pt solid #b5dfc9; }
    .estado.alerta { background: #fdeeee; color: #a3232f; border: 0.6pt solid #f2bcc1; }
    .estado.pendiente { background: #fdf5e7; color: #8a5208; border: 0.6pt solid #f0d6a8; }

    .ficha { margin-top: 2.5mm; }
    .ficha td { border: 0.6pt solid #e2e2de; padding: 1.8mm 2.6mm; width: 25%; background: #fff; }
    .etq { font-size: 5.8pt; color: #6b6b66; text-transform: uppercase; letter-spacing: 0.7pt; }
    .val { font-size: 8.6pt; font-weight: bold; margin-top: 0.6mm; }
    .val.grande { font-size: 15pt; color: #d7141a; }

    .miniatura { border: 0.6pt solid #e2e2de; border-radius: 2mm; padding: 1.5mm; text-align: center; background: #f7f7f5; }
    .kpis td { padding: 0.9mm; width: 25%; }
    .kpi { border: 0.6pt solid #e2e2de; border-radius: 2mm; padding: 2mm 2.6mm; background: #f7f7f5; }
    .kpi .num { font-size: 14pt; font-weight: bold; }
    .kpi .etq { margin-top: 0.5mm; }
    .kpi.oscuro { background: #d7141a; border-color: #d7141a; }
    .kpi.oscuro .num, .kpi.oscuro .etq { color: #fff; }
    .kpi.alerta { background: #fdeeee; border-color: #f2bcc1; }
    .kpi.alerta .num, .kpi.alerta .etq { color: #a3232f; }

    .h1 { font-size: 13pt; font-weight: bold; margin: 0; }
    .h1 span { font-size: 7.2pt; font-weight: normal; color: #6b6b66; }
    .h2 { font-size: 9.4pt; font-weight: bold; margin: 3mm 0 1.4mm 0; }
    .h2 span { font-size: 6.8pt; font-weight: normal; color: #6b6b66; }
    .barra-titulo { border-left: 1.4mm solid #d7141a; padding-left: 2.4mm; margin-bottom: 2.5mm; }

    .paso { background: #1d1d1b; color: #fff; font-size: 6pt; font-weight: bold; border-radius: 1mm; padding: 0.4mm 1.4mm; }
    .ruta-tabla td { padding: 1.1mm 1.8mm; border-bottom: 0.5pt solid #f0f0ed; font-size: 7.2pt; vertical-align: middle; }

    /* ---------- Árbol de ensamble ---------- */
    .arbol td { padding: 0.9mm 1.6mm; border-bottom: 0.4pt solid #ececE8; vertical-align: middle; }
    .arbol tr.raiz td { background: #1d1d1b; color: #fff; font-weight: bold; padding: 1.8mm 2mm; border: 0; }
    .arbol tr.sub td { background: #fdecec; font-weight: bold; border-top: 0.8pt solid #f2b8ba; }
    .arbol .rama { font-family: 'DejaVu Sans Mono', monospace; color: #a1a19b; width: 7mm; }
    .num-sub { background: #d7141a; color: #fff; font-weight: bold; border-radius: 1mm; padding: 0.3mm 1.4mm; font-size: 7pt; }
    .item { font-family: 'DejaVu Sans Mono', monospace; font-size: 6.6pt; color: #d7141a; font-weight: bold; }

    /* ---------- Despiece detallado ---------- */
    .sub-cab { margin-top: 3.5mm; }
    .sub-cab td { background: #1d1d1b; color: #fff; padding: 2mm 2.6mm; vertical-align: middle; }
    .sub-cab .n { background: #d7141a; width: 10mm; text-align: center; font-weight: bold; font-size: 11pt; border-radius: 2mm 0 0 0; }
    .sub-cab .nombre { font-weight: bold; font-size: 9.6pt; letter-spacing: 0.3pt; }
    .sub-cab .ultima { border-radius: 0 2mm 0 0; }
    .sub-cab .dato { text-align: right; font-size: 6.4pt; color: #d4d4cf; white-space: nowrap; }
    .sub-cab .dato b { display: block; font-size: 9pt; color: #fff; }

    .det tr.avisos td { padding-top: 0; font-size: 6pt; color: #a3232f; }
    .det th { background: #fdecec; color: #3a3a37; font-size: 5.7pt; font-weight: bold; text-transform: uppercase;
              letter-spacing: 0.3pt; padding: 1.3mm 1.2mm; border-bottom: 0.8pt solid #f2b8ba; text-align: left; vertical-align: bottom; }
    .det td { padding: 1.3mm 1.2mm; border-bottom: 0.5pt solid #f0f0ed; font-size: 6.9pt; }
    .det tr.par td { background: #fafaf8; }
    .det tr.revisar td { background: #fdf1f2; }
    .det td.marca { border-left: 1.2mm solid transparent; padding-left: 1mm; }
    .det tr.revisar td.marca { border-left-color: #d9434f; }
    .det tr.total td { background: #f4f4f1; font-weight: bold; border-top: 0.8pt solid #f2b8ba; border-bottom: 0; }
    .det tr { page-break-inside: avoid; }
    .codigo { font-family: 'DejaVu Sans Mono', monospace; font-size: 6pt; color: #6b6b66; }
    .clave-mat { font-family: 'DejaVu Sans Mono', monospace; font-weight: bold; font-size: 7pt; }
    .medidas { font-family: 'DejaVu Sans Mono', monospace; font-size: 7.2pt; font-weight: bold; white-space: nowrap; }
    .producir { font-weight: bold; font-size: 8.4pt; color: #9f0f14; }
    .etiqueta { font-size: 5.4pt; font-weight: bold; border-radius: 0.8mm; padding: 0.1mm 0.9mm; }
    .etiqueta.revisar { color: #a3232f; border: 0.6pt solid #d9434f; }
    .etiqueta.comprado { color: #8a5208; border: 0.6pt solid #e0b064; }
    .aviso { font-size: 6pt; color: #a3232f; margin-top: 0.4mm; }
    .nota { font-size: 6pt; color: #4a4a46; margin-top: 0.4mm; }

    /* ---------- Tablas de lista (compras, comprados, ensamble) ---------- */
    .lista th { background: #1d1d1b; color: #fff; font-size: 6pt; text-transform: uppercase; letter-spacing: 0.4pt;
                padding: 1.7mm 2mm; text-align: left; }
    .lista td { padding: 1.5mm 2mm; border-bottom: 0.5pt solid #f0f0ed; }
    .lista tr.par td { background: #fafaf8; }

    /* ---------- Hojas por área ---------- */
    .area-banda td { background: #d7141a; color: #fff; padding: 2.6mm 3mm; vertical-align: middle; }
    .area-banda .cod { font-size: 12pt; font-weight: bold; border: 1pt solid #fff; border-radius: 1.4mm; padding: 0.6mm 1.8mm; }
    .area-banda .nombre { font-size: 15pt; font-weight: bold; }
    .area-banda .sub { font-size: 7pt; color: #fdecec; }
    .grupo td { background: #fdecec; font-weight: bold; font-size: 7.2pt; padding: 1.3mm 1.6mm; border-bottom: 0.8pt solid #f2b8ba; }
    .casilla { display: inline-block; width: 3.6mm; height: 3.6mm; border: 0.8pt solid #1d1d1b; border-radius: 0.6mm; }
    .linea-llenar { border-bottom: 0.6pt solid #a1a19b; height: 4mm; }

    .firmas td { width: 33.3%; padding: 0 5mm; text-align: center; font-size: 6.8pt; color: #6b6b66; }
    .firmas .linea { border-top: 0.7pt solid #1d1d1b; padding-top: 1.4mm; color: #1d1d1b; font-weight: bold; }
    .descargo { margin-top: 3mm; font-size: 6.4pt; color: #6b6b66; border: 0.6pt dashed #d4d4cf; border-radius: 1.6mm; padding: 2mm 3mm; }
</style>
</head>
<body>

{{-- Encabezado: se repite en todas las hojas --}}
<div class="cabeza">
    <table><tr>
        <td style="width: 52mm;">@if (is_file(public_path('img/logo-sula-pdf.jpg')))<img src="data:image/jpeg;base64,{{ base64_encode(file_get_contents(public_path('img/logo-sula-pdf.jpg'))) }}" style="height: 5mm; vertical-align: middle;" alt="SULA">@else<span class="sello">SULA</span>@endif &nbsp;Despiece de producción</td>
        <td class="centro"><span class="clv">{{ $plano->clave }}</span> · {{ \Illuminate\Support\Str::limit($info['mueble'], 70) }}</td>
        <td class="derecha" style="width: 70mm;">
            @if ($info['pedido'])<b style="color: #1d1d1b;">{{ $info['pedido'] }}</b> · @endif v{{ $info['version'] }} · {{ number_format($totales['muebles']) }} mueble(s)
            @unless ($info['aprobado']) · <b class="rojo">SIN APROBAR</b>@endunless
        </td>
    </tr></table>
</div>

{{-- Pie: "Página X de Y" lo escribe el controlador a la derecha --}}
<div class="pie">
    <table><tr>
        <td>SULA Core · {{ $info['origen'] }}</td>
        <td class="centro">Generado {{ $generado }} por {{ $usuario }}</td>
        <td class="derecha" style="width: 30mm;"></td>
    </tr></table>
</div>

{{-- =================================================================== --}}
{{-- 1. PORTADA                                                          --}}
{{-- =================================================================== --}}
<table class="hero">
    <tr>
        <td class="izq">
            <div class="ceja">DESPIECE DE PRODUCCIÓN · SUBENSAMBLES Y COMPONENTES</div>
            <div class="clave" @if (mb_strlen($plano->clave) > 20) style="font-size: {{ mb_strlen($plano->clave) > 40 ? 12 : 16 }}pt;" @endif>{{ $plano->clave }}</div>
            <div class="mueble">{{ \Illuminate\Support\Str::limit($info['mueble'], 150) }}</div>
        </td>
        <td class="der">
            <div class="qr"><img src="{{ $qr }}" alt="QR"><div>Escanea para abrir el plano</div></div>
        </td>
    </tr>
</table>

@if ($totales['por_revisar'] > 0)
    <div class="estado alerta"><b>Atención: {{ $totales['por_revisar'] }} componente(s) por revisar.</b> Tienen datos que no se pudieron leer del plano (material, cantidad o medidas). Verifícalos contra el plano antes de cortar.</div>
@elseif (! $info['aprobado'])
    <div class="estado pendiente"><b>Sin aprobar.</b> Todos los componentes tienen datos completos; falta aprobar el despiece antes de mandarlo a producción.</div>
@else
    <div class="estado ok"><b>Listo para producción.</b> Despiece aprobado y sin componentes por revisar.</div>
@endif

<table class="ficha">
    <tr>
        <td><div class="etq">Cliente</div><div class="val">{{ $info['cliente'] }}</div></td>
        <td><div class="etq">Pedido / OT</div><div class="val">{{ $info['pedido'] ?? '—' }}</div></td>
        <td><div class="etq">Fecha de entrega</div><div class="val">{{ $info['entrega'] ?? '—' }}</div></td>
        <td><div class="etq">Muebles a producir</div><div class="val grande">{{ number_format($totales['muebles']) }}</div></td>
    </tr>
    <tr>
        <td><div class="etq">Acabado</div><div class="val">{{ $info['acabado'] }}</div></td>
        <td><div class="etq">Revisión del plano</div><div class="val">{{ $plano->revision }}@if ($info['modelo'] && $info['modelo'] !== $plano->clave) · {{ $info['modelo'] }}@endif</div></td>
        <td><div class="etq">Despiece</div><div class="val">v{{ $info['version'] }} · {{ $info['estado'] }}</div><div class="chico">{{ $info['fecha'] }}</div></td>
        <td><div class="etq">Archivo</div><div class="val" style="font-weight: normal; font-size: 6.8pt;">{{ $info['archivo'] }}</div></td>
    </tr>
</table>

<table style="margin-top: 2.5mm;">
    <tr>
        <td style="width: 44%; padding-right: 2.5mm;">
            <div class="miniatura">
                @if ($miniatura)
                    <img src="{{ $miniatura }}" alt="Plano" style="width: {{ min($mini_ancho, 100) }}mm;">
                @else
                    <div style="padding: 28mm 0;" class="tenue">Vista del plano no disponible</div>
                @endif
            </div>
        </td>
        <td>
            <table class="kpis">
                <tr>
                    <td><div class="kpi"><div class="num">{{ $totales['subensambles'] }}</div><div class="etq">Subensambles</div></div></td>
                    <td><div class="kpi"><div class="num">{{ $totales['componentes'] }}</div><div class="etq">Componentes distintos</div></div></td>
                    <td><div class="kpi"><div class="num">{{ $totales['piezas_mueble'] }}</div><div class="etq">Piezas por mueble</div></div></td>
                    <td><div class="kpi oscuro"><div class="num">{{ $totales['a_producir'] }}</div><div class="etq">Piezas a producir</div></div></td>
                </tr>
                <tr>
                    <td><div class="kpi"><div class="num">{{ $totales['fabricados'] }} / {{ $totales['comprados'] }}</div><div class="etq">Fabricados / comprados</div></div></td>
                    <td><div class="kpi"><div class="num">{{ $totales['kg_lamina'] }}</div><div class="etq">kg de lámina (neto)</div></div></td>
                    <td><div class="kpi"><div class="num">{{ $totales['m2_pintura'] }}</div><div class="etq">m² a pintar</div></div></td>
                    <td><div @class(['kpi', 'alerta' => $totales['por_revisar'] > 0])><div class="num">{{ $totales['por_revisar'] }}</div><div class="etq">{{ $totales['por_revisar'] ? 'Por revisar' : 'Todo revisado' }}</div></div></td>
                </tr>
            </table>

            <p class="h2">Ruta de producción <span>· áreas que intervienen, en orden de planta</span></p>
            <table class="ruta-tabla">
                @foreach ($areas as $a)
                    <tr>
                        <td style="width: 9mm;"><span class="paso">{{ $a['codigo'] }}</span></td>
                        <td class="b">{{ $a['nombre'] }}</td>
                        <td class="derecha tenue">{{ $a['renglones'] }} componente(s)</td>
                        <td class="derecha b mono" style="width: 24mm;">{{ $a['total'] }} pzas</td>
                    </tr>
                @endforeach
                <tr>
                    <td><span class="paso" style="background: #d7141a;">ENS</span></td>
                    <td class="b">Ensamble</td>
                    <td class="derecha tenue">{{ $totales['subensambles'] }} subensamble(s)</td>
                    <td class="derecha b mono">{{ number_format($totales['muebles']) }} mueble(s)</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- =================================================================== --}}
{{-- 2. ÁRBOL DE ENSAMBLE                                                --}}
{{-- =================================================================== --}}
<div class="salto"></div>
<div class="barra-titulo">
    <p class="h1">Árbol de ensamble <span>· estructura del mueble: subensambles y sus componentes</span></p>
    <div class="chico">Cant. = por subensamble · Por mueble = cant. × subensamble · A producir = por mueble × {{ number_format($totales['muebles']) }} · medidas en mm (largo × ancho × espesor)</div>
</div>

<table class="arbol">
    <thead><tr class="raiz">
        <td colspan="3">{{ $info['mueble'] }} <span style="font-weight: normal; color: #f2b8ba;">· {{ $plano->clave }}</span></td>
        <td class="derecha" style="width: 34mm;">Medidas</td>
        <td style="width: 30mm;">Material</td>
        <td class="derecha" style="width: 12mm;">Cant.</td>
        <td class="derecha" style="width: 15mm;">Por mueble</td>
        <td class="derecha" style="width: 17mm;">A producir</td>
    </tr></thead>
    @foreach ($subs as $si => $s)
        <tr class="sub">
            <td class="rama">{{ $loop->last ? '└' : '├' }}</td>
            <td colspan="2"><span class="num-sub">{{ $si + 1 }}</span> &nbsp;{{ $s['nombre'] }}
                <span class="chico" style="font-weight: normal;">· {{ $s['componentes'] }} componente(s)@if ($s['peso']) · {{ $s['peso'] }} c/u @endif @if ($s['pagina']) · hoja {{ $s['pagina'] }}@endif</span></td>
            <td></td><td></td>
            <td class="derecha mono">× {{ $s['cantidad'] }}</td>
            <td class="derecha mono">{{ $s['cantidad'] }}</td>
            <td class="derecha mono producir">{{ $s['a_producir'] }}</td>
        </tr>
        @foreach ($s['piezas'] as $p)
            <tr>
                <td class="rama">{{ $loop->parent->last ? ' ' : '│' }}</td>
                <td class="rama" style="width: 5mm;">{{ $loop->last ? '└' : '├' }}</td>
                <td>
                    <span class="item">{{ $p['item'] }}</span> &nbsp;{{ $p['descripcion'] }}
                    @if ($p['comprado'])<span class="etiqueta comprado">COMPRADO</span>@endif
                    @if ($p['revisar'])<span class="etiqueta revisar">REVISAR</span>@endif
                </td>
                <td class="derecha medidas">{{ $p['medidas'] }}</td>
                <td>@if ($p['material_clave'])<span class="clave-mat">{{ $p['material_clave'] }}</span>@else<span class="chico">{{ \Illuminate\Support\Str::limit($p['material_texto'] ?: '—', 22) }}</span>@endif</td>
                <td class="derecha mono">{{ $p['cantidad'] }}</td>
                <td class="derecha mono">{{ $p['por_mueble'] }}</td>
                <td class="derecha mono b">{{ $p['a_producir'] }}</td>
            </tr>
        @endforeach
    @endforeach
</table>

{{-- =================================================================== --}}
{{-- 3. DESPIECE DETALLADO POR SUBENSAMBLE                               --}}
{{-- =================================================================== --}}
<div class="salto"></div>
<div class="barra-titulo">
    <p class="h1">Despiece detallado <span>· cada componente con su material, medidas, peso, pintura y ruta</span></p>
    <div class="chico">Medidas en mm · Área / long. y peso son de UNA pieza · Total = a producir × medida · Hoja = página del plano donde viene dibujada</div>
</div>

@foreach ($subs as $s)
    <div class="junto">
        <table class="sub-cab">
            <tr>
                <td class="n">{{ $s['numero'] }}</td>
                <td>
                    <div class="nombre">{{ $s['nombre'] }}</div>
                    <div style="font-size: 6.4pt; color: #d4d4cf;">{{ $s['componentes'] }} componente(s) · {{ $s['fabricados'] }} fabricado(s) · {{ $s['unidades'] }} pieza(s) por subensamble @if ($s['pagina'])· hoja {{ $s['pagina'] }} del plano @endif</div>
                </td>
                <td class="dato" style="width: 20mm;"><b>× {{ $s['cantidad'] }}</b>por mueble</td>
                <td class="dato" style="width: 22mm;"><b>{{ $s['a_producir'] }}</b>a producir</td>
                <td class="dato ultima" style="width: 26mm;"><b>{{ $s['peso'] ?? '—' }}</b>peso lámina c/u</td>
            </tr>
        </table>
    </div>
    <table class="det">
        <thead>
            <tr>
                {{-- Anchos de todas las columnas. dompdf les suma el relleno (2.4 mm c/u): el total cabe en los 257 mm de la hoja --}}
                <th style="width: 7mm;">Item</th>
                <th style="width: 52mm;">Componente</th>
                <th style="width: 32mm;">Material</th>
                <th class="derecha" style="width: 22mm;">Medidas<br>L × A × E</th>
                <th class="derecha" style="width: 14mm;">Área / long.<br>c/u</th>
                <th class="derecha" style="width: 11mm;">Peso<br>c/u</th>
                <th class="derecha" style="width: 12mm;">Pintura<br>c/u</th>
                <th class="derecha" style="width: 7mm;">Cant.</th>
                <th class="derecha" style="width: 9mm;">Por<br>mueble</th>
                <th class="derecha" style="width: 11mm;">A<br>producir</th>
                <th class="derecha" style="width: 15mm;">Total<br>material</th>
                <th class="centro" style="width: 6mm;">Hoja</th>
                <th style="width: 16mm;">Ruta</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($s['piezas'] as $j => $p)
                <tr @class(['revisar' => $p['revisar'], 'par' => ! $p['revisar'] && $j % 2 === 1])>
                    <td class="marca"><span class="item">{{ $p['item'] }}</span></td>
                    <td>
                        <span class="b">{{ $p['descripcion'] }}</span>
                        @if ($p['comprado'])<span class="etiqueta comprado">COMPRADO</span>@endif
                        @if ($p['revisar'])<span class="etiqueta revisar">REVISAR</span>@endif
                        <div class="codigo">{{ $p['codigo'] }}</div>
                        @if ($p['notas'])<div class="nota">{{ $p['notas'] }}</div>@endif
                    </td>
                    <td>
                        @if ($p['material_clave'])
                            <span class="clave-mat">{{ $p['material_clave'] }}</span>
                            <div class="chico">{{ $p['material_desc'] }}</div>
                            @if ($p['material_texto'] && $p['material_texto'] !== mb_strtoupper((string) $p['material_desc']))<div class="chico">Plano: {{ $p['material_texto'] }}</div>@endif
                        @else
                            <span class="b">{{ $p['material_texto'] ?: '—' }}</span>
                            <div class="rojo" style="font-size: 5.8pt;">sin material del catálogo</div>
                        @endif
                        @if ($p['espesor'] !== '—')<div class="chico">Espesor: <b style="color: #1d1d1b;">{{ $p['espesor'] }}</b></div>@endif
                    </td>
                    <td class="derecha medidas">{{ $p['medidas'] }}</td>
                    <td class="derecha mono">{{ $p['area'] }}</td>
                    <td class="derecha mono">{{ $p['peso'] }}</td>
                    <td class="derecha mono">{{ $p['pintura_m2'] }}</td>
                    <td class="derecha mono">{{ $p['cantidad'] }}</td>
                    <td class="derecha mono">{{ $p['por_mueble'] }}</td>
                    <td class="derecha producir">{{ $p['a_producir'] }}</td>
                    <td class="derecha mono">{{ $p['medida_total'] }}@if ($p['peso_total'] !== '—')<div class="chico">{{ $p['peso_total'] }}</div>@endif</td>
                    <td class="centro mono">{{ $p['pagina'] ?? '—' }}</td>
                    <td class="chico" style="color: #1d1d1b;">{{ $p['ruta_texto'] ?: '—' }}</td>
                </tr>
                @if ($p['avisos'])
                    <tr @class(['avisos', 'revisar' => $p['revisar']])>
                        <td class="marca"></td>
                        <td colspan="12">⚠ {{ implode('  ·  ', $p['avisos']) }}</td>
                    </tr>
                @endif
            @endforeach
            <tr class="total">
                <td></td>
                <td colspan="6">Total {{ $s['nombre'] }}</td>
                <td class="derecha mono">{{ $s['unidades'] }}</td>
                <td></td>
                <td class="derecha producir">{{ $s['a_producir'] }} sub.</td>
                <td class="derecha mono">{{ $s['peso_total'] ?? '' }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>
@endforeach

{{-- =================================================================== --}}
{{-- 4. COMPONENTES COMPRADOS                                            --}}
{{-- =================================================================== --}}
@if ($comprados)
    <div class="salto"></div>
    <div class="barra-titulo">
        <p class="h1">Componentes comprados <span>· herraje, tornillería y empaque: se surten del almacén, no se fabrican</span></p>
        <div class="chico">Total para {{ number_format($totales['muebles']) }} mueble(s), sumando todos los subensambles donde aparece</div>
    </div>
    <table class="lista">
        <thead>
            <tr>
                <th style="width: 8mm;">#</th>
                <th>Componente</th>
                <th style="width: 50mm;">Material del catálogo</th>
                <th style="width: 70mm;">Va en</th>
                <th class="derecha" style="width: 20mm;">A surtir</th>
                <th class="centro" style="width: 12mm;">Surtido</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($comprados as $k => $c)
                <tr @class(['par' => $k % 2 === 1])>
                    <td class="mono tenue">{{ $k + 1 }}</td>
                    <td class="b">{{ $c['descripcion'] }}@if ($c['revisar']) <span class="etiqueta revisar">REVISAR</span>@endif</td>
                    <td>@if ($c['material_clave'])<span class="clave-mat">{{ $c['material_clave'] }}</span> <span class="chico">{{ $c['material_desc'] }}</span>@else<span class="tenue">—</span>@endif</td>
                    <td class="chico">{{ $c['subensambles'] }}</td>
                    <td class="derecha producir">{{ $c['total'] }}</td>
                    <td class="centro"><span class="casilla"></span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

{{-- =================================================================== --}}
{{-- 5. MATERIAL A COMPRAR                                               --}}
{{-- =================================================================== --}}
@if ($materiales)
    <div class="salto"></div>
    <div class="barra-titulo">
        <p class="h1">Material para el pedido <span>· {{ number_format($totales['muebles']) }} mueble(s) · con {{ $totales['merma_pct'] }}% de merma</span></p>
        <div class="chico">Presentaciones aproximadas, sin acomodo de cortes (nesting). El peso es el neto de la lámina.</div>
    </div>
    <table class="lista">
        <thead>
            <tr>
                <th style="width: 15mm;">Clave</th>
                <th>Material</th>
                <th class="derecha" style="width: 20mm;">Piezas</th>
                <th class="derecha" style="width: 26mm;">Neto</th>
                <th class="derecha" style="width: 26mm;">Con merma</th>
                <th style="width: 50mm;">Pedir</th>
                <th class="derecha" style="width: 22mm;">Peso</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($materiales as $k => $m)
                <tr @class(['par' => $k % 2 === 1])>
                    <td class="clave-mat">{{ $m['clave'] }}</td>
                    <td>{{ $m['descripcion'] }}</td>
                    <td class="derecha mono">{{ $m['piezas'] }}</td>
                    <td class="derecha mono">{{ $m['neto'] }}</td>
                    <td class="derecha mono">{{ $m['con_merma'] }}</td>
                    <td class="b turq">{{ $m['pedir'] }}</td>
                    <td class="derecha mono">{{ $m['peso'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($leyenda)
    <p class="h2" style="margin-top: 5mm;">Leyenda de materiales del plano</p>
    <table class="lista">
        @foreach ($leyenda as $codigo => $texto)
            <tr @class(['par' => $loop->even])><td class="clave-mat" style="width: 15mm;">{{ $codigo }}</td><td>{{ $texto }}</td></tr>
        @endforeach
    </table>
@endif

{{-- =================================================================== --}}
{{-- 6. UNA HOJA POR ÁREA (para entregar a cada estación)                --}}
{{-- =================================================================== --}}
@foreach ($areas as $a)
    <div class="salto"></div>
    <table class="area-banda">
        <tr>
            <td style="width: 18mm;" class="centro"><span class="cod">{{ $a['codigo'] }}</span></td>
            <td>
                <div class="nombre">{{ $a['nombre'] }}</div>
                <div class="sub">{{ $plano->clave }} · {{ $info['mueble'] }}@if ($info['pedido']) · {{ $info['pedido'] }}@endif @if ($info['entrega']) · entrega {{ $info['entrega'] }}@endif</div>
            </td>
            <td class="derecha">
                <div style="font-size: 16pt; font-weight: bold;">{{ $a['total'] }}</div>
                <div class="sub">piezas en esta área · {{ $a['renglones'] }} distintas</div>
            </td>
            <td style="width: 20mm; background: #fff; padding: 1mm;"><img src="{{ $qr }}" style="width: 18mm; height: 18mm;" alt="QR"></td>
        </tr>
    </table>
    <table class="det" style="margin-top: 2mm;">
        <thead>
            <tr>
                <th style="width: 10mm;">Item</th>
                <th style="width: 70mm;">Componente</th>
                <th style="width: 40mm;">Subensamble</th>
                <th class="derecha" style="width: 30mm;">Medidas L × A × E</th>
                <th class="derecha" style="width: 15mm;">A producir</th>
                <th class="centro" style="width: 16mm;">Hechas</th>
                <th class="centro" style="width: 8mm;">OK</th>
                <th style="width: 20mm;">Fecha</th>
                <th style="width: 22mm;">Firma</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($a['grupos'] as $g)
                <tr class="grupo"><td colspan="4">{{ $g['clave'] }} <span style="font-weight: normal;">{{ $g['descripcion'] }}</span></td><td class="derecha mono">{{ $g['total'] }}</td><td colspan="4"></td></tr>
                @foreach ($g['filas'] as $j => $p)
                    <tr @class(['revisar' => $p['revisar'], 'par' => ! $p['revisar'] && $j % 2 === 1])>
                        <td class="marca"><span class="item">{{ $p['item'] }}</span></td>
                        <td>
                            <span class="b">{{ $p['descripcion'] }}</span>@if ($p['revisar']) <span class="etiqueta revisar">REVISAR</span>@endif
                            @if ($p['espesor'] !== '—')<div class="chico">Espesor {{ $p['espesor'] }}</div>@endif
                            @if ($p['notas'])<div class="nota">{{ $p['notas'] }}</div>@endif
                            <div class="chico">Ruta: {{ $p['ruta_texto'] }}</div>
                        </td>
                        <td class="chico">{{ $p['subensamble'] }}</td>
                        <td class="derecha medidas">{{ $p['medidas'] }}</td>
                        <td class="derecha producir">{{ $p['a_producir'] }}</td>
                        <td><div class="linea-llenar"></div></td>
                        <td class="centro"><span class="casilla"></span></td>
                        <td><div class="linea-llenar"></div></td>
                        <td><div class="linea-llenar"></div></td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
    <table class="firmas junto" style="margin-top: 8mm;">
        <tr>
            <td><div style="height: 9mm;"></div><div class="linea">Operador</div></td>
            <td><div style="height: 9mm;"></div><div class="linea">Supervisor de {{ $a['nombre'] }}</div></td>
            <td><div style="height: 9mm;"></div><div class="linea">Calidad</div></td>
        </tr>
    </table>
@endforeach

{{-- =================================================================== --}}
{{-- 7. HOJA DE ENSAMBLE                                                 --}}
{{-- =================================================================== --}}
<div class="salto"></div>
<table class="area-banda">
    <tr>
        <td style="width: 18mm; background: #1d1d1b;" class="centro"><span class="cod">ENS</span></td>
        <td style="background: #1d1d1b;">
            <div class="nombre">Ensamble</div>
            <div class="sub">{{ $plano->clave }} · {{ $info['mueble'] }}@if ($info['pedido']) · {{ $info['pedido'] }}@endif @if ($info['entrega']) · entrega {{ $info['entrega'] }}@endif</div>
        </td>
        <td class="derecha" style="background: #1d1d1b;">
            <div style="font-size: 16pt; font-weight: bold;">{{ number_format($totales['muebles']) }}</div>
            <div class="sub">mueble(s) a ensamblar</div>
        </td>
        <td style="width: 20mm; background: #fff; padding: 1mm;"><img src="{{ $qr }}" style="width: 18mm; height: 18mm;" alt="QR"></td>
    </tr>
</table>
<table class="lista" style="margin-top: 2mm;">
    <thead>
        <tr>
            <th style="width: 10mm;">#</th>
            <th>Subensamble</th>
            <th class="derecha" style="width: 20mm;">Por mueble</th>
            <th class="derecha" style="width: 22mm;">A ensamblar</th>
            <th class="derecha" style="width: 24mm;">Componentes</th>
            <th class="derecha" style="width: 22mm;">Peso c/u</th>
            <th class="centro" style="width: 18mm;">Hechos</th>
            <th class="centro" style="width: 10mm;">OK</th>
            <th style="width: 20mm;">Fecha</th>
            <th style="width: 22mm;">Firma</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($subs as $k => $s)
            <tr @class(['par' => $k % 2 === 1])>
                <td><span class="num-sub">{{ $s['numero'] }}</span></td>
                <td class="b">{{ $s['nombre'] }}</td>
                <td class="derecha mono">{{ $s['cantidad'] }}</td>
                <td class="derecha producir">{{ $s['a_producir'] }}</td>
                <td class="derecha mono">{{ $s['componentes'] }}</td>
                <td class="derecha mono">{{ $s['peso'] ?? '—' }}</td>
                <td><div class="linea-llenar"></div></td>
                <td class="centro"><span class="casilla"></span></td>
                <td><div class="linea-llenar"></div></td>
                <td><div class="linea-llenar"></div></td>
            </tr>
        @endforeach
    </tbody>
</table>
<div class="descargo">
    Las cantidades "a producir" ya multiplican: componente × subensamble × {{ number_format($totales['muebles']) }} mueble(s).
    Medidas en milímetros (largo × ancho × espesor). El espesor se deduce del calibre o del material.
    La ruta de producción es una propuesta del sistema según el material y las notas del plano.
    @if ($totales['por_revisar'] > 0)<b class="rojo">Hay {{ $totales['por_revisar'] }} componente(s) por revisar.</b>@endif
</div>

<table class="firmas junto" style="margin-top: 6mm;">
    <tr>
        <td><div style="height: 9mm;"></div><div class="linea">Elaboró</div>Ingeniería</td>
        <td><div style="height: 9mm;"></div><div class="linea">Revisó</div>Producción</td>
        <td><div style="height: 9mm;"></div><div class="linea">Autorizó</div>Gerencia</td>
    </tr>
</table>

</body>
</html>
