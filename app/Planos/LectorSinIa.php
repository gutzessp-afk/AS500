<?php

namespace App\Planos;

/**
 * Despiece SIN IA: lee lo que el plano ya trae escrito, en el lugar donde SolidWorks siempre lo pone.
 *
 *   - Cuadro de datos de cada hoja:  DESCRIPCIÓN | PIEZAS POR MODELO | MATERIAL  (+ medidas L: y A:)
 *   - Tablas de partes de los ensambles:  N.º DE ELEMENTO | DESCRIPCION | MATERIAL | CANTIDAD
 *   - Tablas de herraje:  No. | NOMBRE | PIEZAS
 *
 * Trabaja con las palabras y su posición en la hoja (pdftotext -bbox), así que es instantáneo y gratis.
 * Devuelve la MISMA forma que la IA, para pasar por el mismo Normalizador (catálogo, avisos, revisión).
 * Lo que no encuentra (medidas que solo están dibujadas) queda con aviso para que una persona lo complete.
 * NO toca la base de datos (por eso se puede probar sin Laravel).
 */
final class LectorSinIa
{
    /** Etiquetas del cuadro de datos (sin acentos, sin ":"). */
    private const ETIQUETAS = [
        'DESCRIPCION', 'PIEZAS POR MODELO', 'MATERIAL', 'CORTE', 'DIBUJO', 'ESCALA', 'ACOT', 'CLIENTE', 'CAMBIO',
        'FECHA', 'ELABORO', 'MODELO', 'L', 'A', 'APROBO', 'REVISO', 'ACABADO', 'LINEA', 'HOJA', 'NOTA', 'DATOS', 'COTAS',
    ];

    private const COL_DESCRIPCION = ['DESCRIPCION', 'DESCRIPTION', 'NOMBRE', 'CONCEPTO'];

    private const COL_CANTIDAD = ['CANTIDAD', 'CANT', 'CANT.', 'PIEZAS', 'QTY', 'QTY.', 'PZAS', 'PZS'];

    private const COL_LARGO = ['LARGO', 'LONG', 'LONG.', 'LONGITUD'];

    private const COL_ANCHO = ['ANCHO'];

    private const COL_ESPESOR = ['ESP', 'ESP.', 'ESPESOR', 'CALIBRE'];

    private const COL_NOTAS = ['NOTAS', 'NOTA', 'OBSERVACIONES', 'OBS', 'OBS.', 'ESPECIFICACIONES', 'COMENTARIOS'];

    private const COL_NUMERO = ['NO.', 'NO', 'N.º', 'Nº', 'N°', 'ITEM', 'ÍTEM', 'PARTIDA', '#'];

    /**
     * Lo mismo que leer(), pero con el TEXTO de cada página como lo da `pdftotext -layout` (para pruebas sin PDF).
     * Cada carácter mide 5 puntos de ancho y cada renglón 10 de alto.
     *
     * @param  array<int, string>  $paginas  número de página → texto
     */
    public static function leerTextos(array $paginas): array
    {
        $palabrasPorPagina = [];
        foreach ($paginas as $n => $texto) {
            $palabras = [];
            foreach (preg_split('/\R/u', $texto) as $i => $renglon) {
                preg_match_all('/\S+/u', $renglon, $m, PREG_OFFSET_CAPTURE);
                foreach ($m[0] as [$t, $byte]) {
                    $col = mb_strlen(substr($renglon, 0, $byte));
                    $palabras[] = ['t' => $t, 'x0' => $col * 5.0, 'x1' => ($col + mb_strlen($t)) * 5.0, 'y0' => $i * 10.0, 'y1' => $i * 10.0 + 8];
                }
            }
            $palabrasPorPagina[$n] = $palabras;
        }

        return self::leer($palabrasPorPagina);
    }

    /**
     * @param  array<int, list<array{t: string, x0: float, y0: float, x1: float, y1: float}>>  $paginas  número de página → palabras
     * @return array{plano: array, subensambles: list<array>}
     */
    public static function leer(array $paginas): array
    {
        $hojas = [];
        foreach ($paginas as $n => $palabras) {
            if ($palabras) {
                $hojas[$n] = self::leerHoja($palabras, (int) $n);
            }
        }

        return self::armar($hojas);
    }

    /** Lo que trae una hoja: su cuadro de datos y sus tablas. */
    public static function leerHoja(array $palabras, int $pagina): array
    {
        $lineas = self::lineas($palabras);
        $etiquetas = self::etiquetas($lineas);

        $cuadro = [
            'descripcion' => self::celda($palabras, $etiquetas, 'DESCRIPCION'),
            'piezas' => self::celda($palabras, $etiquetas, 'PIEZAS POR MODELO'),
            'material' => self::celda($palabras, $etiquetas, 'MATERIAL'),
            'cliente' => self::celda($palabras, $etiquetas, 'CLIENTE', 1),
            'modelo' => self::celda($palabras, $etiquetas, 'MODELO', 1),
            'acabado' => self::celda($palabras, $etiquetas, 'ACABADO'),
            'largo' => self::medidaJunto($lineas, $etiquetas, 'L'),
            'ancho' => self::medidaJunto($lineas, $etiquetas, 'A'),
        ];

        // Hoja de detalle "V.T." (vista de taller): repite piezas para acotarlas, no suma cantidades
        $detalle = (bool) array_filter($palabras, fn ($w) => preg_match('/^V\.\s?T\.?$/u', self::llave($w['t'])));

        return ['pagina' => $pagina, 'cuadro' => $cuadro, 'tablas' => self::tablas($lineas, $pagina), 'detalle' => $detalle];
    }

    // ------------------------------------------------------------------
    // Armar el despiece con todas las hojas
    // ------------------------------------------------------------------

    private static function armar(array $hojas): array
    {
        $plano = ['modelo' => null, 'descripcion' => null, 'cliente' => null, 'acabado' => null];
        foreach ($hojas as $h) {
            foreach (['modelo', 'descripcion', 'cliente', 'acabado'] as $k) {
                $plano[$k] ??= $h['cuadro'][$k] ?: null;
            }
        }
        // El modelo es la clave SULA (2-1-0037-0010) si aparece en algún cuadro
        foreach ($hojas as $h) {
            if (preg_match('/\b\d-\d-\d{4}-\d{4}\b/', (string) $h['cuadro']['modelo'], $m)) {
                $plano['modelo'] = $m[0];
                break;
            }
        }

        $subs = [];
        $sueltas = [];
        $detalles = [];
        foreach ($hojas as $h) {
            $c = $h['cuadro'];
            if ($h['detalle'] ?? false) {
                foreach ($h['tablas'] as $t) {
                    array_push($detalles, ...$t['filas']);
                }

                continue;
            }
            $esGeneral = $c['descripcion'] && self::llave($c['descripcion']) === self::llave((string) $plano['descripcion']);
            foreach ($h['tablas'] as $t) {
                $nombre = $t['titulo'] ?? ($t['herraje'] ? 'HERRAJE DE ARMADO' : ($esGeneral || ! $c['descripcion'] ? Normalizador::SIN_SUBENSAMBLE : self::nombreSub($c['descripcion'])));
                $cantidad = $t['herraje'] || $esGeneral ? '1' : self::entero($c['piezas']);
                $subs[] = ['nombre' => $nombre, 'cantidad' => $cantidad, 'pagina' => $h['pagina'], 'piezas' => $t['filas'], 'herraje' => $t['herraje']];
            }
            // Hoja de una pieza (tiene cuadro pero no tabla): pieza con medidas
            if (! $h['tablas'] && $c['descripcion'] && ! $esGeneral) {
                [$largo, $ancho] = self::medidasDe($c['descripcion']);
                $sueltas[] = [
                    'descripcion' => self::nombreSub($c['descripcion']),
                    'material' => self::sinEtiquetas($c['material']),
                    'cantidad' => self::entero($c['piezas']),
                    'largo_mm' => $c['largo'] ?? $largo,
                    'ancho_mm' => $c['ancho'] ?? $ancho,
                    'pagina' => $h['pagina'],
                    'notas' => 'Leído del cuadro de la hoja '.$h['pagina'],
                ];
            }
        }

        // Una pieza suelta que ya aparece en la tabla de un ensamble: solo le completa medidas y material
        foreach ($sueltas as $i => $p) {
            foreach ($subs as $s => $sub) {
                foreach ($sub['piezas'] as $f => $fila) {
                    if (self::parecidos($fila['descripcion'], $p['descripcion'])) {
                        $subs[$s]['piezas'][$f]['largo_mm'] ??= $p['largo_mm'];
                        $subs[$s]['piezas'][$f]['ancho_mm'] ??= $p['ancho_mm'];
                        $subs[$s]['piezas'][$f]['material'] = $fila['material'] ?: $p['material'];
                        $subs[$s]['piezas'][$f]['pagina'] ??= $p['pagina'];
                        unset($sueltas[$i]);

                        continue 3;
                    }
                }
            }
        }

        // Hojas de detalle V.T.: solo completan medidas, material y notas de piezas que ya están en un ensamble
        foreach ($detalles as $p) {
            foreach ($subs as $s => $sub) {
                foreach ($sub['piezas'] as $f => $fila) {
                    if (self::parecidos($fila['descripcion'], $p['descripcion'])) {
                        $subs[$s]['piezas'][$f]['largo_mm'] ??= $p['largo_mm'];
                        $subs[$s]['piezas'][$f]['ancho_mm'] ??= $p['ancho_mm'];
                        $subs[$s]['piezas'][$f]['material'] = $fila['material'] ?: $p['material'];
                        $subs[$s]['piezas'][$f]['notas'] = $fila['notas'] ?: $p['notas'];
                    }
                }
            }
        }

        // Un ensamble que aparece como renglón de otro ensamble: se quita el renglón (ya está desglosado)
        foreach ($subs as $s => $sub) {
            foreach ($subs as $o => $otro) {
                if ($o === $s) {
                    continue;
                }
                foreach ($otro['piezas'] as $f => $fila) {
                    if (self::mismoNombre($fila['descripcion'], $sub['nombre'])) {
                        $subs[$s]['cantidad'] ??= $fila['cantidad'];
                        unset($subs[$o]['piezas'][$f]);
                    }
                }
            }
        }

        // Sin repetidos: una hoja suelta que es un ensamble ya desglosado, o la misma pieza en dos hojas (vista y detalle)
        $vistas = [];
        foreach ($sueltas as $i => $p) {
            $llave = self::llave($p['descripcion']);
            $esEnsamble = (bool) array_filter($subs, fn ($sub) => self::parecidos($sub['nombre'], $p['descripcion']));
            if ($esEnsamble || isset($vistas[$llave])) {
                unset($sueltas[$i]);

                continue;
            }
            $vistas[$llave] = true;
        }

        if ($sueltas) {
            $subs[] = ['nombre' => Normalizador::SIN_SUBENSAMBLE, 'cantidad' => '1', 'pagina' => null, 'piezas' => array_values($sueltas), 'herraje' => false];
        }

        $subs = array_values(array_filter(array_map(function ($s) {
            $s['piezas'] = array_values($s['piezas']);
            unset($s['herraje']);

            return $s;
        }, $subs), fn ($s) => $s['piezas']));

        return ['plano' => $plano, 'subensambles' => $subs];
    }

    // ------------------------------------------------------------------
    // Tablas de partes
    // ------------------------------------------------------------------

    private static function tablas(array $lineas, int $pagina): array
    {
        $tablas = [];
        foreach ($lineas as $i => $linea) {
            // Puede haber dos tablas lado a lado en el mismo renglón
            $encabezados = self::encabezados($linea);
            foreach ($encabezados as $k => $cols) {
                $desc = $cols['desc'];
                $izq = min($cols['num']['x0'] ?? $desc['x0'], $desc['x0']) - 70;
                $der = $cols['der'];
                if ($k > 0) {
                    $izq = max($izq, $encabezados[$k - 1]['der'] + 2);
                }
                if (isset($encabezados[$k + 1])) {
                    $der = min($der, ($encabezados[$k + 1]['num']['x0'] ?? $encabezados[$k + 1]['desc']['x0']) - 5);
                    $encabezados[$k]['der'] = $der;
                }
                $alto = max(6.0, $linea['y1'] - $linea['y0']);
                $tabla = self::tabla($lineas, $i, $cols, $izq, $der, $alto, $pagina);
                if ($tabla) {
                    $tablas[] = $tabla;
                }
            }
        }

        return $tablas;
    }

    /** Una tabla a partir de su encabezado (renglones abajo o, si no hay, arriba). */
    private static function tabla(array $lineas, int $i, array $cols, float $izq, float $der, float $alto, int $pagina): ?array
    {
        $filas = self::filas(self::renglones($lineas, $i, 1, $izq, $der, $alto), $cols, $pagina);
        if (! $filas) {
            // Tabla anclada abajo (SolidWorks): el encabezado va al pie y los renglones crecen hacia arriba
            $filas = self::filas(self::renglones($lineas, $i, -1, $izq, $der, $alto), $cols, $pagina);
        }
        if (! $filas) {
            return null;
        }
        $titulo = self::tituloArriba($lineas, $i, $izq, $der);
        $herraje = in_array(self::llave($cols['desc']['t']), ['NOMBRE'], true) || ($titulo && str_contains($titulo, 'HERRAJE'));
        if ($herraje) {
            // En el herraje la descripción ES el material ("TUERCA REMACHE 3/8"), igual que con la IA
            $filas = array_map(fn ($f) => ['material' => $f['material'] ?: $f['descripcion']] + $f, $filas);
        }

        return ['titulo' => $titulo, 'herraje' => $herraje, 'filas' => $filas];
    }

    /** Renglones de una tabla a partir del encabezado, hacia abajo ($paso = 1) o hacia arriba (-1), hasta un hueco grande. */
    private static function renglones(array $lineas, int $i, int $paso, float $izq, float $der, float $alto): array
    {
        $renglones = [];
        $ultimoY = $paso > 0 ? $lineas[$i]['y1'] : $lineas[$i]['y0'];
        for ($j = $i + $paso; $j >= 0 && $j < count($lineas); $j += $paso) {
            $pal = array_values(array_filter($lineas[$j]['palabras'], fn ($w) => $w['x0'] >= $izq && $w['x1'] <= $der));
            if (! $pal) {
                continue;
            }
            $hueco = $paso > 0 ? $lineas[$j]['y0'] - $ultimoY : $ultimoY - $lineas[$j]['y1'];
            if ($hueco > $alto * 2.6) {
                break;
            }
            $texto = self::llave(self::unir($pal));
            if (str_contains($texto, '\\')) {
                continue;   // ruta del archivo (E:\SUBURBIA\…), no es parte de la tabla
            }
            if (preg_match('/^(NOTA|DESCRIPCION|N\.?º? DE|ELEMENTO|ITEM)\b/u', $texto) && ! preg_match('/^NOTAS?\b.*\d/u', $texto)) {
                if ($texto === 'ELEMENTO' || str_starts_with($texto, 'N')) {
                    $ultimoY = $paso > 0 ? $lineas[$j]['y1'] : $lineas[$j]['y0'];

                    continue;   // segunda línea del encabezado ("N.º DE / ELEMENTO")
                }
                break;
            }
            $renglones[] = ['y' => ($lineas[$j]['y0'] + $lineas[$j]['y1']) / 2, 'palabras' => $pal];
            $ultimoY = $paso > 0 ? $lineas[$j]['y1'] : $lineas[$j]['y0'];
        }

        return $renglones;
    }

    /**
     * Encabezados de tabla en esta línea (puede haber dos lado a lado).
     * Cada uno: desc, cant, mat|null, num|null, largo|null, ancho|null, esp|null, notas|null y der (límite derecho).
     */
    private static function encabezados(array $linea): array
    {
        // Se parte la línea donde empieza otra columna de descripción (con su número justo antes)
        $grupos = [[]];
        $palabras = $linea['palabras'];
        foreach ($palabras as $k => $w) {
            $t = self::llave($w['t']);
            $actual = &$grupos[count($grupos) - 1];
            $yaTiene = (bool) array_filter($actual, fn ($o) => in_array(self::llave($o['t']), self::COL_DESCRIPCION, true));
            if ($yaTiene && in_array($t, self::COL_NUMERO, true) && in_array(self::llave($palabras[$k + 1]['t'] ?? ''), self::COL_DESCRIPCION, true)) {
                unset($actual);
                $grupos[] = [$w];

                continue;
            }
            if ($yaTiene && in_array($t, self::COL_DESCRIPCION, true)) {
                unset($actual);
                $grupos[] = [$w];

                continue;
            }
            $actual[] = $w;
            unset($actual);
        }
        $lista = [];
        foreach ($grupos as $g) {
            if ($cols = self::encabezado($g)) {
                $lista[] = $cols;
            }
        }

        return $lista;
    }

    /** ¿Estas palabras son el encabezado de una tabla? */
    private static function encabezado(array $palabras): ?array
    {
        $c = ['desc' => null, 'cant' => null, 'mat' => null, 'num' => null, 'largo' => null, 'ancho' => null, 'esp' => null, 'notas' => null];
        foreach ($palabras as $k => $w) {
            $t = self::llave($w['t']);
            if (str_ends_with($w['t'], ':')) {
                continue;   // es etiqueta del cuadro, no columna
            }
            if (in_array($t, self::COL_DESCRIPCION, true)) {
                $c['desc'] ??= $w;
            } elseif ((in_array($t, self::COL_CANTIDAD, true) || preg_match('/\/CANT\.?$/', $t)) && self::llave($palabras[$k + 1]['t'] ?? '') !== 'POR') {
                $c['cant'] ??= $w;
            } elseif ($t === 'MATERIAL') {
                $c['mat'] ??= $w;
            } elseif (in_array($t, self::COL_NUMERO, true)) {
                $c['num'] ??= $w;
            } elseif (in_array($t, self::COL_LARGO, true)) {
                $c['largo'] ??= $w;
            } elseif (in_array($t, self::COL_ANCHO, true)) {
                $c['ancho'] ??= $w;
            } elseif (in_array($t, self::COL_ESPESOR, true)) {
                $c['esp'] ??= $w;
            } elseif (in_array($t, self::COL_NOTAS, true)) {
                $c['notas'] ??= $w;
            }
        }
        if (! $c['desc'] || ! $c['cant'] || $c['cant']['x0'] <= $c['desc']['x1']) {
            return null;
        }
        if ($c['mat'] && $c['mat']['x0'] <= $c['desc']['x1']) {
            $c['mat'] = null;
        }
        foreach (['largo', 'ancho', 'esp', 'notas'] as $k) {
            if ($c[$k] && $c[$k]['x0'] <= $c['desc']['x1']) {
                $c[$k] = null;
            }
        }
        $c['der'] = max(array_map(fn ($w) => $w['x1'], array_filter([$c['cant'], $c['mat'], $c['largo'], $c['ancho'], $c['esp']]))) + 40;
        if ($c['notas']) {
            $c['der'] = max($c['der'], $c['notas']['x1'] + 260);
        }

        return $c;
    }

    /** Convierte los renglones de una tabla en piezas. Un renglón sin número se pega al renglón numerado más cercano. */
    private static function filas(array $renglones, array $cols, int $pagina): array
    {
        $desc = $cols['desc'];
        $mat = $cols['mat'];
        $numericas = array_filter(['cant' => $cols['cant'], 'largo' => $cols['largo'], 'ancho' => $cols['ancho'], 'esp' => $cols['esp']]);
        $dimensiones = array_filter([$cols['largo'], $cols['ancho'], $cols['esp']]);
        $zonaIzq = $dimensiones ? min(array_column($dimensiones, 'x0')) - 12 : INF;
        $zonaDer = $dimensiones ? max(array_column($dimensiones, 'x1')) + 25 : -INF;
        $numerados = [];
        $sueltos = [];
        foreach ($renglones as $r) {
            $pal = $r['palabras'];
            $numero = null;
            if (preg_match('/^\d{1,3}$/', $pal[0]['t']) && $pal[0]['x1'] < $desc['x0'] + 5) {
                $numero = (int) array_shift($pal)['t'];
            }
            // Notas: lo que empieza bajo la columna NOTAS
            $notas = [];
            if ($cols['notas']) {
                foreach ($pal as $k => $w) {
                    if ($w['x0'] >= $cols['notas']['x0'] - 8) {
                        $notas[] = $w;
                        unset($pal[$k]);
                    }
                }
            }
            // Números bajo CANTIDAD / LARGO / ANCHO / ESP.: cada número a la columna más cercana (sin repetir)
            $valores = [];
            foreach (array_reverse($pal, true) as $k => $w) {
                $esNumero = preg_match('/^\d+([.,]\d+)?$/', $w['t']);
                $esEspesor = preg_match('/^(C\.?|CAL\.?)?\d+([.,\/]\d+)?"?$/iu', $w['t']);
                if (! $esNumero && ! $esEspesor) {
                    continue;
                }
                $centroW = ($w['x0'] + $w['x1']) / 2;
                $mejor = null;
                $dist = INF;
                foreach ($numericas as $nombre => $col) {
                    if (isset($valores[$nombre]) || (! $esNumero && $nombre !== 'esp')) {
                        continue;
                    }
                    $d = abs($centroW - ($col['x0'] + $col['x1']) / 2);
                    if ($d < max(30, $col['x1'] - $col['x0']) && $d < $dist) {
                        $dist = $d;
                        $mejor = $nombre;
                    }
                }
                if ($mejor) {
                    $valores[$mejor] = str_replace(',', '.', $w['t']);
                    unset($pal[$k]);
                }
            }
            // Lo que queda en la zona de medidas (ej. perfil 2 3/4"x1") va a las notas
            foreach ($pal as $k => $w) {
                if ($w['x0'] >= $zonaIzq && $w['x1'] <= $zonaDer) {
                    array_unshift($notas, $w);
                    unset($pal[$k]);
                }
            }
            usort($notas, fn ($a, $b) => [$a['y0'], $a['x0']] <=> [$b['y0'], $b['x0']]);
            $pal = array_values($pal);
            [$textoDesc, $textoMat] = self::partirDescMaterial($pal, $mat);
            $fila = ['y' => $r['y'], 'numero' => $numero, 'descripcion' => $textoDesc, 'material' => $textoMat, 'cantidad' => $valores['cant'] ?? null,
                'largo' => $valores['largo'] ?? null, 'ancho' => $valores['ancho'] ?? null, 'esp' => $valores['esp'] ?? null, 'notas' => self::unir($notas)];
            $cantidad = $fila['cantidad'];
            if ($numero !== null || $cantidad !== null) {
                $numerados[] = $fila;
            } elseif ($textoDesc !== '' || $textoMat !== '') {
                $sueltos[] = $fila;
            }
        }
        if (! $numerados) {
            return [];
        }
        // Texto que se partió en varias líneas (p. ej. "HILO DE NYLON… / (100LB) LONGITUD 3 METROS")
        foreach ($sueltos as $s) {
            usort($numerados, fn ($a, $b) => abs($a['y'] - $s['y']) <=> abs($b['y'] - $s['y']));
            $k = 0;
            $antes = $s['y'] < $numerados[$k]['y'];
            $numerados[$k]['descripcion'] = trim($antes ? $s['descripcion'].' '.$numerados[$k]['descripcion'] : $numerados[$k]['descripcion'].' '.$s['descripcion']);
            $numerados[$k]['material'] = trim($numerados[$k]['material'].' '.$s['material']);
            $numerados[$k]['notas'] = trim($numerados[$k]['notas'].' '.$s['notas']);
        }
        usort($numerados, fn ($a, $b) => [$a['numero'] ?? 999, $a['y']] <=> [$b['numero'] ?? 999, $b['y']]);

        $filas = [];
        foreach ($numerados as $f) {
            if ($f['descripcion'] === '') {
                continue;
            }
            $f['descripcion'] = self::sinEtiquetas($f['descripcion']);
            $f['material'] = self::sinEtiquetas($f['material']);
            [$largo, $ancho] = self::medidasDe($f['descripcion']);
            $material = $f['material'] ?: self::materialEnTexto($f['descripcion']);
            if ($f['esp'] !== null && $material !== '' && ! preg_match('/\b(CAL|C)\.?\s*\d/u', self::llave($material))) {
                $material .= ' '.(preg_match('/^\d+$/', $f['esp']) && (int) $f['esp'] >= 8 && (int) $f['esp'] <= 26 ? 'CAL. '.$f['esp'] : $f['esp']);
            }
            $filas[] = [
                'descripcion' => $f['descripcion'],
                'material' => $material,
                'cantidad' => $f['cantidad'],
                'largo_mm' => $f['largo'] ?? $largo,
                'ancho_mm' => $f['ancho'] ?? $ancho,
                'pagina' => $pagina,
                'notas' => self::sinEtiquetas($f['notas']),
            ];
        }

        return $filas;
    }

    /** Separa descripción y material en el hueco horizontal más cercano a la columna MATERIAL. */
    private static function partirDescMaterial(array $pal, ?array $mat): array
    {
        if (! $mat || count($pal) < 2) {
            return [self::unir($pal), ''];
        }
        $corte = null;
        $mejor = INF;
        for ($k = 1; $k < count($pal); $k++) {
            $hueco = $pal[$k]['x0'] - $pal[$k - 1]['x1'];
            if ($hueco > 7) {
                $d = abs($pal[$k]['x0'] - $mat['x0']);
                if ($d < $mejor && $pal[$k]['x1'] > $mat['x0'] - 60) {
                    $mejor = $d;
                    $corte = $k;
                }
            }
        }
        if ($corte === null) {
            // Sin hueco claro: lo que empieza a la derecha del inicio de la columna es material
            $corte = count($pal);
            foreach ($pal as $k => $w) {
                if ($w['x0'] >= $mat['x0'] - 10) {
                    $corte = $k;
                    break;
                }
            }
        }

        return [self::unir(array_slice($pal, 0, $corte)), self::unir(array_slice($pal, $corte))];
    }

    /** Título de la tabla: la línea de texto pegada arriba del encabezado ("HERRAJE PARA INSTALACION"). */
    private static function tituloArriba(array $lineas, int $i, float $izq, float $der): ?string
    {
        for ($j = $i - 1; $j >= max(0, $i - 2); $j--) {
            $pal = array_values(array_filter($lineas[$j]['palabras'], fn ($w) => $w['x0'] >= $izq && $w['x1'] <= $der));
            if (! $pal || $lineas[$i]['y0'] - $lineas[$j]['y1'] > 14) {
                continue;
            }
            $texto = mb_strtoupper(self::unir($pal));
            if (preg_match('/HERRAJE|TORNILLER|ACCESORIO|KIT|INSTALACI/u', self::llave($texto)) && mb_strlen($texto) <= 60) {
                return $texto;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Cuadro de datos
    // ------------------------------------------------------------------

    /** Etiquetas del cuadro ("DESCRIPCIÓN:", "PIEZAS POR MODELO:", "L:") con su posición. */
    private static function etiquetas(array $lineas): array
    {
        $etiquetas = [];
        foreach ($lineas as $linea) {
            $pal = $linea['palabras'];
            foreach ($pal as $k => $w) {
                if (! str_ends_with($w['t'], ':')) {
                    continue;
                }
                // Hasta 2 palabras pegadas antes: "PIEZAS POR MODELO:"
                $frase = [$w];
                for ($b = $k - 1; $b >= max(0, $k - 2); $b--) {
                    if ($frase[0]['x0'] - $pal[$b]['x1'] > 6) {
                        break;
                    }
                    array_unshift($frase, $pal[$b]);
                }
                while ($frase) {
                    $nombre = rtrim(self::llave(self::unir($frase)), ':');
                    if (in_array($nombre, self::ETIQUETAS, true)) {
                        $etiquetas[] = ['nombre' => $nombre, 'x0' => $frase[0]['x0'], 'x1' => $w['x1'], 'y0' => $w['y0'], 'y1' => $w['y1']];
                        break;
                    }
                    array_shift($frase);
                }
            }
        }

        return $etiquetas;
    }

    /** Texto que está DEBAJO de una etiqueta, dentro de su columna, hasta la siguiente etiqueta. */
    private static function celda(array $palabras, array $etiquetas, string $nombre, int $maxLineas = 3): string
    {
        // Si hay varias etiquetas iguales (el cuadro de revisiones también trae "DESCRIPCION:"),
        // manda la que comparte renglón con PIEZAS POR MODELO o MATERIAL (el cuadro de la pieza)
        $candidatas = array_values(array_filter($etiquetas, fn ($e) => $e['nombre'] === $nombre));
        $hermana = fn ($e, array $nombres) => (bool) array_filter($etiquetas, fn ($o) => $o !== $e && abs($o['y0'] - $e['y0']) < 3 && in_array($o['nombre'], $nombres, true));
        $buenas = array_values(array_filter($candidatas, fn ($e) => $hermana($e, ['PIEZAS POR MODELO', 'MATERIAL', 'DESCRIPCION'])));
        $candidatas = $buenas ?: array_values(array_filter($candidatas, fn ($e) => ! $hermana($e, ['CAMBIO', 'ELABORO'])));

        $mejor = '';
        foreach ($candidatas as $e) {
            // Límite derecho: la siguiente etiqueta en la misma línea
            $der = $e['x0'] + 260;
            $abajo = $e['y1'] + 48;
            foreach ($etiquetas as $o) {
                if ($o === $e) {
                    continue;
                }
                if (abs($o['y0'] - $e['y0']) < 3 && $o['x0'] > $e['x0'] + 2) {
                    $der = min($der, $o['x0'] - 2);
                }
                if ($o['y0'] > $e['y1'] + 1 && $o['x0'] < $der && $o['x1'] > $e['x0'] - 3) {
                    $abajo = min($abajo, $o['y0'] - 0.5);
                }
            }
            // El valor suele empezar un poco antes de que termine la etiqueta: se compara por el centro
            $centroEtiqueta = ($e['y0'] + $e['y1']) / 2;
            $pal = array_values(array_filter($palabras, fn ($w) => $w['x0'] >= $e['x0'] - 4 && $w['x0'] < $der
                && ($w['y0'] + $w['y1']) / 2 > $centroEtiqueta + 2 && ($w['y0'] + $w['y1']) / 2 < $abajo + 1 && ! str_ends_with($w['t'], ':')));
            $texto = implode(' ', array_slice(array_map(fn ($l) => self::unir($l['palabras']), self::lineas($pal)), 0, $maxLineas));
            if (mb_strlen($texto) > mb_strlen($mejor)) {
                $mejor = $texto;
            }
        }

        return trim($mejor);
    }

    /** Medida escrita a la derecha de "L:" o "A:" en la misma línea. */
    private static function medidaJunto(array $lineas, array $etiquetas, string $nombre): ?string
    {
        foreach ($etiquetas as $e) {
            if ($e['nombre'] !== $nombre) {
                continue;
            }
            foreach ($lineas as $linea) {
                if (abs($linea['y0'] - $e['y0']) > 3) {
                    continue;
                }
                foreach ($linea['palabras'] as $w) {
                    if ($w['x0'] > $e['x1'] - 1 && $w['x0'] - $e['x1'] < 70 && preg_match('/^(\d+(?:[.,]\d+)?)\s*(mm)?$/i', $w['t'], $m)) {
                        return str_replace(',', '.', $m[1]);
                    }
                }
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Utilidades
    // ------------------------------------------------------------------

    /** Agrupa palabras en líneas (misma altura) ordenadas de arriba a abajo y de izquierda a derecha. */
    public static function lineas(array $palabras): array
    {
        usort($palabras, fn ($a, $b) => [$a['y0'], $a['x0']] <=> [$b['y0'], $b['x0']]);
        $lineas = [];
        foreach ($palabras as $w) {
            $centro = ($w['y0'] + $w['y1']) / 2;
            $n = count($lineas);
            if ($n && abs($lineas[$n - 1]['centro'] - $centro) <= max(2.0, ($w['y1'] - $w['y0']) * 0.45)) {
                $lineas[$n - 1]['palabras'][] = $w;
                $lineas[$n - 1]['y1'] = max($lineas[$n - 1]['y1'], $w['y1']);
            } else {
                $lineas[] = ['centro' => $centro, 'y0' => $w['y0'], 'y1' => $w['y1'], 'palabras' => [$w]];
            }
        }
        foreach ($lineas as &$l) {
            usort($l['palabras'], fn ($a, $b) => $a['x0'] <=> $b['x0']);
        }

        return $lineas;
    }

    private static function unir(array $palabras): string
    {
        return trim(implode(' ', array_map(fn ($w) => $w['t'], $palabras)));
    }

    /** Mayúsculas sin acentos ni espacios dobles, para comparar. */
    public static function llave(string $s): string
    {
        $s = strtr(mb_strtoupper(trim($s)), ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);

        return preg_replace('/\s+/', ' ', $s);
    }

    /** "VAGUETA 02 MRCO RECEPTOR" ≈ "C008 VAGUETA 02 MRCO RECEPTOR" (sin códigos ni signos). */
    private static function parecidos(string $a, string $b): bool
    {
        $limpia = fn ($s) => trim(preg_replace('/\s+/', ' ', preg_replace('/\b[A-Z]?\d{3,}[A-Z0-9-]*\b|[^A-Z0-9 ]/', ' ', self::llave($s))));
        [$a, $b] = [$limpia($a), $limpia($b)];
        if (mb_strlen($a) < 4 || mb_strlen($b) < 4) {
            return false;
        }

        return $a === $b || str_contains($a, $b) || str_contains($b, $a);
    }

    /** Mismo nombre completo, sin códigos ni el prefijo "clave_" ("9-9-9999-0001_PATA" = "PATA", pero "REFUERZO PATA" ≠ "PATA"). */
    private static function mismoNombre(string $a, string $b): bool
    {
        $limpia = fn ($s) => trim(preg_replace('/\s+/', ' ', preg_replace('/\b[A-Z]?\d{3,}[A-Z0-9-]*\b|[^A-Z0-9 ]/', ' ', self::llave(self::nombreSub($s)))));

        return mb_strlen($limpia($a)) >= 4 && $limpia($a) === $limpia($b);
    }

    private static function entero(?string $s): ?string
    {
        return $s !== null && preg_match('/\b(\d{1,4})\b/', $s, $m) && (int) $m[1] > 0 ? (string) (int) $m[1] : null;
    }

    /** "697 X 284 X 17 mm" → [697, 284]  ·  "835 X 830mm" → [835, 830] */
    public static function medidasDe(string $s): array
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:MM)?\s*[X×]\s*(\d+(?:[.,]\d+)?)/iu', $s, $m)) {
            return [str_replace(',', '.', $m[1]), str_replace(',', '.', $m[2])];
        }

        return [null, null];
    }

    /** Quita "L: 245" / "A:35" que se cuelan de las celdas de medidas. */
    private static function sinEtiquetas(string $s): string
    {
        $s = preg_replace('/\bREV\.?\s*\d+\b/iu', ' ', $s);   // "REV.02" del nombre del archivo que se cuela

        return trim(preg_replace('/\s+/', ' ', preg_replace('/\b[LA]:\s*[\d.,]*/u', ' ', $s)));
    }

    /** "2-1-0072-0007_POSTE CENTRAL" → "POSTE CENTRAL" (lo que va después del último "_"). */
    private static function nombreSub(string $s): string
    {
        $s = self::sinEtiquetas($s);
        if (str_contains($s, '_')) {
            $despues = trim(substr($s, strrpos($s, '_') + 1));
            if (mb_strlen($despues) >= 3) {
                return $despues;
            }
        }

        return $s;
    }

    /** "…; EN LAMINA" o "… CAL 18" dentro de la descripción. */
    private static function materialEnTexto(string $s): string
    {
        if (preg_match('/;\s*EN\s+(.+)$/iu', $s, $m)) {
            return trim($m[1]);
        }

        return '';
    }
}
