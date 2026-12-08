<?php

namespace App\Matriz;

use App\Ia\ErrorIa;
use App\Ia\Groq;
use App\Planos\ExtractorPdf;
use App\Planos\LectorSinIa;
use RuntimeException;

/**
 * Lee la matriz de corte que hace ingeniería (v0.7 §3.5 y §4.3), SIN IA:
 *   - PDF: la tabla # · DESCRIPCIÓN · MATERIAL · CANT. · LARGO · ANCHO · NOTAS · PÁG. · ÁREA · CANT. TOTAL.
 *     Se usan las posiciones de las palabras (pdftotext -bbox): cada celda está centrada en su renglón,
 *     así que cada palabra pertenece al renglón (# de pieza o "×N" de subensamble) más cercano en altura.
 *   - Excel (.xlsx): busca el renglón de encabezados y lee por nombre de columna (con X por proceso o columna ÁREA).
 * Groq solo entra si el PDF no trae una tabla que se pueda leer (se le manda el TEXTO, no el PDF).
 *
 * Regresa: clave, modelo, cliente, revision, acabado, dimensiones, total_producir,
 *          subensambles [{nombre, pagina, por_mueble, piezas: [{n, descripcion, material, cantidad, largo, ancho, notas, pagina, area, procesos}]}],
 *          avisos [texto], metodo LECTOR|IA.
 */
final class LectorMatrizIngenieria
{
    /** Áreas que no son procesos de SULA: la pieza no pasa por áreas y no es un aviso. */
    private const SIN_PROCESO = ['HERRAJE', 'EMPAQUE', 'COMPRA', 'PROVEEDOR', 'PINTURA', 'ENSAMBLE', 'MADERA', 'VIDRIO', 'ACRILICO', 'IMPRESION', 'ELECTRICO', 'MELAMINA', 'MDF'];

    public static function leerArchivo(string $ruta, string $nombre = ''): array
    {
        $ext = strtolower(pathinfo($nombre ?: $ruta, PATHINFO_EXTENSION));
        if (in_array($ext, ['xlsx', 'xlsm'], true)) {
            return self::leerFilas(LectorXlsx::filas($ruta));
        }
        if ($ext !== 'pdf' && ! str_starts_with((string) file_get_contents($ruta, false, null, 0, 5), '%PDF')) {
            throw new RuntimeException('Sube la matriz en PDF o en Excel (.xlsx).');
        }

        return self::leerPdf($ruta);
    }

    public static function leerPdf(string $ruta): array
    {
        $pdf = new ExtractorPdf($ruta);
        $paginas = [];
        for ($p = 1, $n = $pdf->paginas(); $p <= $n; $p++) {
            $paginas[] = $pdf->palabras($p);
        }
        $r = self::leerPalabras($paginas);

        // Sin tabla legible: Groq lee el texto (si hay clave). Si no, se regresa lo que hubo y la pantalla lo dice.
        if (! self::totalPiezas($r) && config('sula.groq.api_key')) {
            $texto = '';
            for ($p = 1; $p <= min($n, 6); $p++) {
                $texto .= "\n--- Página {$p} ---\n".$pdf->texto($p);
            }
            $ia = self::leerConIa($texto);
            if (self::totalPiezas($ia)) {
                return $ia + $r;
            }
        }

        return $r;
    }

    /**
     * El corazón del lector de PDF, sin archivos (las pruebas le pasan palabras inventadas).
     *
     * @param  list<list<array{t: string, x0: float, y0: float, x1: float, y1: float}>>  $paginas
     */
    public static function leerPalabras(array $paginas): array
    {
        $r = ['clave' => '', 'modelo' => '', 'cliente' => null, 'revision' => null, 'acabado' => null, 'dimensiones' => null,
            'total_producir' => 1, 'subensambles' => [], 'avisos' => [], 'metodo' => 'LECTOR'];
        $sub = null;   // índice del subensamble actual

        foreach ($paginas as $i => $palabras) {
            $lineas = array_map(fn ($l) => self::unir($l['palabras']), LectorSinIa::lineas($palabras));
            $texto = implode("\n", $lineas);
            if ($i > 0 && preg_match('/RESUMEN POR [ÁA]REA/u', $texto) && ! preg_match('/DESCRIPCI[ÓO]N.*MATERIAL.*CANT/u', $texto)) {
                break;   // después de la tabla viene el resumen por área: ya no hay piezas nuevas
            }
            if ($i === 0) {
                self::encabezado($texto, $r);
            }
            if (preg_match('/PLANO DEFICIENTE:?\s*(.+)$/mu', $texto, $m)) {
                $r['avisos'][] = 'Plano deficiente: '.trim($m[1]);
            }
            foreach (self::renglones($palabras) as $fila) {
                if ($fila['tipo'] === 'sub') {
                    $r['subensambles'][] = ['nombre' => $fila['nombre'] ?: 'SUBENSAMBLE', 'pagina' => $fila['pagina'], 'por_mueble' => $fila['por_mueble'], 'piezas' => []];
                    $sub = count($r['subensambles']) - 1;

                    continue;
                }
                if ($sub === null) {
                    $r['subensambles'][] = ['nombre' => 'GENERAL', 'pagina' => null, 'por_mueble' => 1, 'piezas' => []];
                    $sub = 0;
                }
                $r['subensambles'][$sub]['piezas'][] = $fila['pieza'];
            }
        }
        self::revisar($r);

        return $r;
    }

    /** Datos del encabezado: MODELO, REVISIÓN, CLIENTE, ACABADO, DIMENSIONES, TOTAL A PRODUCIR y el nombre del modelo. */
    private static function encabezado(string $texto, array &$r): void
    {
        $clave = '(\d+(?:-\d+){3})';
        if (preg_match("/MODELO:?\s*{$clave}/u", $texto, $m) || preg_match("/{$clave}/", $texto, $m)) {
            $r['clave'] = $m[1];
        }
        if (preg_match('/REVISI[ÓO]N:?\s*(REV[\s-]*\d+)/iu', $texto, $m)) {
            $r['revision'] = strtoupper(preg_replace('/\s+/', '', $m[1]));
        }
        if (preg_match('/CLIENTE:?\s*(.+?)(?:\s+ACABADO:|\s+FECHA:|$)/mu', $texto, $m)) {
            $r['cliente'] = self::nulo($m[1]);
        }
        if (preg_match('/ACABADO:?\s*(.+?)(?:\s+FECHA:|\s+PEDIDO:|$)/mu', $texto, $m)) {
            $r['acabado'] = self::nulo($m[1]);
        }
        if (preg_match('/DIMENSIONES:?\s*(.+?)(?:\s+PEDIDO:|\s+DIBUJO:|$)/mu', $texto, $m)) {
            $r['dimensiones'] = self::nulo($m[1]);
        }
        if (preg_match('/TOTAL A PRODUCIR:?\s*(\d+)/u', $texto, $m)) {
            $r['total_producir'] = max(1, (int) $m[1]);
        }
        // Nombre: el pie "Matriz de Corte · 2-1-0072-0008 — NOMBRE" o el renglón debajo del título
        if ($r['clave'] && preg_match('/Matriz de Corte\s*·\s*'.preg_quote($r['clave'], '/').'\s*[—–-]\s*(.+?)(?:\s+P[áa]gina\s+\d+.*)?$/mu', $texto, $m)) {
            $r['modelo'] = trim($m[1]);
        } elseif (preg_match('/MATRIZ DE CORTE[^\n]*\n(?:SULA\s+)?(?:MOB\s+)?(.+?)(?:\s+REVISI[ÓO]N:.*)?$/mu', $texto, $m)) {
            $r['modelo'] = trim($m[1]);
        }
    }

    /**
     * Los renglones de la tabla de una página: subensambles (×N) y piezas (#), con sus celdas.
     *
     * @return list<array>
     */
    private static function renglones(array $palabras): array
    {
        $columnas = self::columnas($palabras);
        if (! $columnas) {
            return [];
        }
        $arriba = $columnas['_y1'];
        // Abajo: el pie, las notas o el aviso de plano deficiente
        $abajo = INF;
        foreach (LectorSinIa::lineas($palabras) as $l) {
            $t = self::unir($l['palabras']);
            if ($l['y0'] > $arriba && preg_match('/^(!|NOTAS:|SULA MOB\s*·|PLANO DEFICIENTE|•)/u', $t)) {
                $abajo = min($abajo, $l['y0'] - 0.5);
            }
        }
        $dentro = array_values(array_filter($palabras, fn ($w) => $w['y0'] > $arriba && $w['y1'] < $abajo));
        $col = fn (array $w) => self::columnaDe(($w['x0'] + $w['x1']) / 2, $columnas);

        // Anclas: número de pieza en "#" y "×N" en CANT. (subensamble)
        $anclas = [];
        foreach ($dentro as $w) {
            $c = $col($w);
            if ($c === 'N' && preg_match('/^\d{1,4}$/', $w['t'])) {
                $anclas[] = ['tipo' => 'pieza', 'y' => ($w['y0'] + $w['y1']) / 2, 'n' => (int) $w['t'], 'celdas' => []];
            } elseif (in_array($c, ['CANT', 'LARGO'], true) && preg_match('/^[×x]\s*(\d+)$/u', $w['t'], $m)) {
                $anclas[] = ['tipo' => 'sub', 'y' => ($w['y0'] + $w['y1']) / 2, 'por_mueble' => (int) $m[1], 'celdas' => []];
            }
        }
        if (! $anclas) {
            return [];
        }
        usort($anclas, fn ($a, $b) => $a['y'] <=> $b['y']);

        // Cada palabra va al ancla más cercana en altura (las celdas están centradas en su renglón)
        foreach ($dentro as $w) {
            $c = $col($w);
            if ($c === null) {
                continue;
            }
            $y = ($w['y0'] + $w['y1']) / 2;
            $mejor = 0;
            foreach ($anclas as $k => $a) {
                if (abs($a['y'] - $y) < abs($anclas[$mejor]['y'] - $y)) {
                    $mejor = $k;
                }
            }
            $anclas[$mejor]['celdas'][$c][] = $w;
        }

        $filas = [];
        foreach ($anclas as $a) {
            $celda = fn (string $c) => self::texto($a['celdas'][$c] ?? []);
            if ($a['tipo'] === 'sub') {
                $pagina = preg_match('/P[áa]g\.?\s*(\d+)/u', $celda('MATERIAL').' '.$celda('DESCRIPCION'), $m) ? (int) $m[1] : null;
                $nombre = trim(preg_replace('/P[áa]g\.?\s*\d+/u', '', $celda('DESCRIPCION')));
                $filas[] = ['tipo' => 'sub', 'nombre' => $nombre, 'pagina' => $pagina, 'por_mueble' => $a['por_mueble']];

                continue;
            }
            $notas = $celda('NOTAS');
            $area = $celda('AREA');
            $material = self::separarPagina($celda('MATERIAL'))[0];
            $cantidad = preg_replace('/[^\d.]/', '', $celda('CANT'));
            $pieza = [
                'n' => $a['n'],
                'descripcion' => $celda('DESCRIPCION'),
                'material' => $material,
                'cantidad' => $cantidad === '' ? null : (float) $cantidad + 0,
                'largo' => self::nulo($celda('LARGO')),
                'ancho' => self::nulo($celda('ANCHO')),
                'notas' => $notas,
                'pagina' => preg_match('/^\d+$/', $celda('PAG')) ? (int) $celda('PAG') : null,
                'area' => $area,
                'total' => self::nulo(preg_replace('/[^\d.]/', '', $celda('TOTAL'))),
            ];
            $pieza['procesos'] = self::areasDe($area, $notas, $material);
            $filas[] = ['tipo' => 'pieza', 'pieza' => $pieza];
        }

        return $filas;
    }

    /**
     * Columnas de la tabla a partir del renglón de encabezados. Como cada encabezado va centrado en su celda,
     * los bordes salen encadenando: fin = 2 × centro − inicio (empezando en el margen izquierdo de la página).
     */
    private static function columnas(array $palabras): ?array
    {
        $desc = null;
        foreach ($palabras as $w) {
            if (preg_match('/^DESCRIPCI[ÓO]N$/u', $w['t'])) {
                $desc = $w;
                break;
            }
        }
        if (! $desc) {
            return null;
        }
        $centro = ($desc['y0'] + $desc['y1']) / 2;
        $banda = array_values(array_filter($palabras, fn ($w) => abs(($w['y0'] + $w['y1']) / 2 - $centro) <= 9));
        usort($banda, fn ($a, $b) => $a['x0'] <=> $b['x0']);

        // Palabras pegadas (o encimadas, como "CANT." sobre "TOTAL") forman un solo encabezado
        $grupos = [];
        foreach ($banda as $w) {
            $n = count($grupos);
            if ($n && $w['x0'] - $grupos[$n - 1]['x1'] < 5) {
                $grupos[$n - 1]['x1'] = max($grupos[$n - 1]['x1'], $w['x1']);
                $grupos[$n - 1]['t'] .= ' '.$w['t'];
                $grupos[$n - 1]['y1'] = max($grupos[$n - 1]['y1'], $w['y1']);
            } else {
                $grupos[] = $w;
            }
        }

        $nombres = [];
        foreach ($grupos as $g) {
            $t = LectorSinIa::llave($g['t']);
            $nombre = match (true) {
                $t === '#' || $t === 'NO.' => 'N',
                str_contains($t, 'DESCRIPCION') => 'DESCRIPCION',
                str_contains($t, 'MATERIAL') => 'MATERIAL',
                str_contains($t, 'CANT') && str_contains($t, 'TOTAL') => 'TOTAL',
                str_contains($t, 'CANT') => 'CANT',
                str_contains($t, 'LARGO') => 'LARGO',
                str_contains($t, 'ANCHO') => 'ANCHO',
                str_contains($t, 'NOTAS') => 'NOTAS',
                str_contains($t, 'PAG') => 'PAG',
                str_contains($t, 'AREA') => 'AREA',
                default => 'OTRA',
            };
            $nombres[] = ['nombre' => $nombre, 'c' => ($g['x0'] + $g['x1']) / 2, 'x0' => $g['x0'], 'x1' => $g['x1'], 'y1' => $g['y1']];
        }
        if (! in_array('CANT', array_column($nombres, 'nombre'), true)) {
            return null;
        }

        $inicio = min(array_map(fn ($w) => $w['x0'], $palabras));
        $bordes = [];
        $encadenado = true;
        foreach ($nombres as $k => $n) {
            $fin = 2 * $n['c'] - $inicio;
            if ($fin <= $n['x1'] || ($k + 1 < count($nombres) && $fin > $nombres[$k + 1]['x0'] + 1)) {
                $encadenado = false;
                break;
            }
            $bordes[] = ['nombre' => $n['nombre'], 'x0' => $inicio, 'x1' => $fin];
            $inicio = $fin;
        }
        if (! $encadenado) {
            // Plan B: punto medio entre encabezados
            $bordes = [];
            foreach ($nombres as $k => $n) {
                $x0 = $k ? ($nombres[$k - 1]['x1'] + $n['x0']) / 2 : -INF;
                $x1 = $k + 1 < count($nombres) ? ($n['x1'] + $nombres[$k + 1]['x0']) / 2 : INF;
                $bordes[] = ['nombre' => $n['nombre'], 'x0' => $x0, 'x1' => $x1];
            }
        }

        return ['_bordes' => $bordes, '_y1' => max(array_column($nombres, 'y1'))];
    }

    private static function columnaDe(float $x, array $columnas): ?string
    {
        foreach ($columnas['_bordes'] as $b) {
            if ($x >= $b['x0'] && $x < $b['x1']) {
                return $b['nombre'] === 'OTRA' ? null : $b['nombre'];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Excel
    // ------------------------------------------------------------------

    /** @param  array<int, array<int, string>>  $filas  fila → columna → texto (LectorXlsx::filas) */
    public static function leerFilas(array $filas): array
    {
        $r = ['clave' => '', 'modelo' => '', 'cliente' => null, 'revision' => null, 'acabado' => null, 'dimensiones' => null,
            'total_producir' => 1, 'subensambles' => [], 'avisos' => [], 'metodo' => 'LECTOR'];

        // Renglón de encabezados: el primero con DESCRIPCIÓN y CANT.
        $cab = null;
        foreach ($filas as $n => $f) {
            $t = LectorSinIa::llave(implode(' | ', $f));
            if (str_contains($t, 'DESCRIPCION') && str_contains($t, 'CANT')) {
                $cab = $n;
                break;
            }
        }
        if ($cab === null) {
            throw new RuntimeException('El Excel no trae el renglón de encabezados (DESCRIPCIÓN, CANT.…).');
        }
        foreach ($filas as $n => $f) {
            if ($n >= $cab) {
                break;
            }
            foreach ($f as $c => $v) {
                // El nombre del modelo va justo debajo de "MATRIZ DE CORTE" (C1 → C2)
                if ($r['modelo'] === '' && LectorSinIa::llave($v) === 'MATRIZ DE CORTE' && trim((string) ($filas[$n + 1][$c] ?? '')) !== '') {
                    $r['modelo'] = trim((string) $filas[$n + 1][$c]);
                }
                if (! $r['clave'] && preg_match('/(\d+(?:-\d+){3})/', $v, $m)) {
                    $r['clave'] = $m[1];
                }
                if (preg_match('/CLIENTE:?\s*(.+)/iu', $v, $m)) {
                    $r['cliente'] = trim($m[1]);
                }
            }
        }

        // Columnas por nombre. "X" toma el nombre del proceso de la columna de junto.
        $col = [];
        $procesos = [];
        $descripciones = [];
        $cabecera = $filas[$cab];
        ksort($cabecera);
        foreach ($cabecera as $c => $v) {
            $t = LectorSinIa::llave($v);
            if ($t === 'X') {
                $siguiente = LectorSinIa::llave($cabecera[$c + 1] ?? '');
                if ($area = self::areaDeEncabezado($siguiente)) {
                    $procesos[$c] = $area;
                }

                continue;
            }
            match (true) {
                str_contains($t, 'DESCRIPCION') => $descripciones[] = $c,
                $t === 'CLAVE' || $t === '#' => $col['CLAVE'] ??= $c,
                str_contains($t, 'MATERIAL') => $col['MATERIAL'] ??= $c,
                str_contains($t, 'CANT') && str_contains($t, 'TOTAL') => $col['TOTAL'] ??= $c,
                str_starts_with($t, 'CANT') => $col['CANT'] ??= $c,
                str_contains($t, 'LARGO') => $col['LARGO'] ??= $c,
                str_contains($t, 'ANCHO') => $col['ANCHO'] ??= $c,
                str_contains($t, 'NOTAS') => $col['NOTAS'] ??= $c,
                str_starts_with($t, 'PAG') => $col['PAG'] ??= $c,
                str_contains($t, 'AREA') && ! self::areaDeEncabezado($t) => $col['AREA'] ??= $c,
                default => null,
            };
            // Columnas que ya son un proceso (con X o número dentro), si no se tomaron por su "X" de junto
            if (($area = self::areaDeEncabezado($t)) && ! in_array($area, $procesos, true) && ! isset($procesos[$c - 1])) {
                $procesos[$c] = $area;
            }
        }
        $dSub = $descripciones[0] ?? null;
        $dPieza = $descripciones[1] ?? $descripciones[0] ?? null;
        $sub = null;
        $n = 0;

        foreach ($filas as $num => $f) {
            if ($num <= $cab) {
                continue;
            }
            $v = fn (?string $k) => $k !== null && isset($col[$k]) ? trim((string) ($f[$col[$k]] ?? '')) : '';
            $textoSub = $dSub !== null ? trim((string) ($f[$dSub] ?? '')) : '';
            $textoPieza = $dPieza !== null ? trim((string) ($f[$dPieza] ?? '')) : '';
            if (preg_match('/^(TIEMPO DE FABRICACI|TOTAL\b|NOTAS?:)/iu', $textoSub.$textoPieza)) {
                break;
            }
            if ($textoSub === '' && $textoPieza === '') {
                continue;
            }
            $clave = $v('CLAVE');
            // v0.7.1 §6: "Pág. 5" en la columna Material es la página del subensamble, no un material
            [$material, $paginaMaterial] = self::separarPagina($v('MATERIAL'));
            $sinMedidas = $v('LARGO') === '' && $v('ANCHO') === '' && $v('NOTAS') === '' && $v('AREA') === '';
            $esSub = count($descripciones) > 1
                ? ($textoSub !== '' && $textoPieza === '')
                : (preg_match('/^\d+-\d+$/', $clave) || ($material === '' && $sinMedidas)
                    || ($sinMedidas && preg_match('/^(MCO|ENS)-/i', $textoPieza)));
            if ($r['modelo'] === '' && $clave === $r['clave'] && $textoSub !== '') {
                $r['modelo'] = $textoSub;   // renglón del modelo (2-1-0072-0008 · NOMBRE)
                $r['total_producir'] = max(1, (int) CalculoMatriz::numero($v('CANT')));

                continue;
            }
            if ($esSub) {
                $r['subensambles'][] = ['nombre' => $textoSub ?: $textoPieza, 'pagina' => (int) $v('PAG') ?: $paginaMaterial,
                    'por_mueble' => max(1, (int) CalculoMatriz::numero(ltrim($v('CANT'), '×xX '))), 'piezas' => []];
                $sub = count($r['subensambles']) - 1;

                continue;
            }
            if ($sub === null) {
                $r['subensambles'][] = ['nombre' => 'GENERAL', 'pagina' => null, 'por_mueble' => 1, 'piezas' => []];
                $sub = 0;
            }
            $marcados = [];
            foreach ($procesos as $c => $area) {
                $x = LectorSinIa::llave((string) ($f[$c] ?? ''));
                // La X va en su columna angosta; algunos la escriben en la del nombre del proceso
                $junto = LectorSinIa::llave((string) ($f[$c + 1] ?? ''));
                if ($x === 'X' || (is_numeric($x) && (float) $x > 0) || (LectorSinIa::llave((string) ($cabecera[$c] ?? '')) === 'X' && $junto === 'X')) {
                    $marcados[] = $area;
                }
            }
            $notas = $v('NOTAS');
            $areaTexto = $v('AREA');
            $cant = $v('CANT');
            $r['subensambles'][$sub]['piezas'][] = [
                'n' => ++$n,
                'descripcion' => $textoPieza ?: $textoSub,
                'material' => $material,
                'cantidad' => $cant === '' ? null : CalculoMatriz::numero($cant) + 0,
                'largo' => self::nulo($v('LARGO')),
                'ancho' => self::nulo($v('ANCHO')),
                'notas' => $notas,
                'pagina' => (int) $v('PAG') ?: $paginaMaterial,
                'area' => $areaTexto,
                'total' => self::nulo($v('TOTAL')),
                'procesos' => $procesos ? array_values(array_unique($marcados)) : self::areasDe($areaTexto, $notas, $material),
            ];
        }
        self::revisar($r);

        return $r;
    }

    /** "Pág. 5" → ['', 5]; cualquier otro material se queda igual. */
    public static function separarPagina(string $material): array
    {
        return preg_match('/^p[aá]g\.?\s*(\d+)$/iu', trim($material), $m) ? ['', (int) $m[1]] : [trim($material), null];
    }

    private static function areaDeEncabezado(string $t): ?string
    {
        return match (true) {
            str_contains($t, 'TUBO') => 'TUBO',          // corte, barrenado y acabados de tubo = área Tubo
            str_contains($t, 'LASER') => 'LASER',
            self::esLamina($t) => 'LAMINA',
            str_contains($t, 'TROQUEL') => 'TROQUEL',
            str_contains($t, 'DOBLEZ') => 'DOBLEZ',
            str_contains($t, 'ALAMBRON') || str_contains($t, 'PUNTEADO') => 'ALAMBRON',
            str_contains($t, 'SOLDAR') => 'SOLDAR',
            default => null,
        };
    }

    // ------------------------------------------------------------------
    // Áreas y avisos
    // ------------------------------------------------------------------

    /**
     * Por qué áreas pasa una pieza, según la columna ÁREA de la matriz (propuesta: se corrige con las casillas).
     *   Corte de tubo → Tubo · Corte de láser → Láser · Doblez → Lámina + Doblez (+ Troquel si lleva barrenos)
     *   Lámina → Lámina (+ Troquel) · Troquel → Lámina + Troquel · Alambrón → Alambrón · "soldar" en notas → Soldar
     *   Herraje, empaque y compras no pasan por áreas.
     */
    public static function areasDe(string $area, string $notas = '', string $material = ''): array
    {
        $a = LectorSinIa::llave($area);
        $n = LectorSinIa::llave($notas);
        $barrenos = (bool) preg_match('/BARREN|PERFORA|TROQUEL/', $n);
        $areas = match (true) {
            str_contains($a, 'TUBO') || str_contains($a, 'PERFIL') => ['TUBO'],
            str_contains($a, 'LASER') => ['LASER'],
            str_contains($a, 'DOBLEZ') => $barrenos ? ['LAMINA', 'TROQUEL', 'DOBLEZ'] : ['LAMINA', 'DOBLEZ'],
            str_contains($a, 'TROQUEL') => ['LAMINA', 'TROQUEL'],
            self::esLamina($a) => $barrenos ? ['LAMINA', 'TROQUEL'] : ['LAMINA'],
            str_contains($a, 'ALAMBR') || str_contains($a, 'PUNTE') => ['ALAMBRON'],
            str_contains($a, 'SOLD') => ['SOLDAR'],
            default => [],
        };
        if ($areas && preg_match('/\bSOLDA/', $n) && ! in_array('SOLDAR', $areas, true)) {
            $areas[] = 'SOLDAR';
        }

        return $areas;
    }

    /** LÁMINA sí, MELAMINA no (la melamina/MDF no pasa por el área de Lámina). */
    private static function esLamina(string $t): bool
    {
        return (bool) preg_match('/(?<!ME)LAMINA/', $t);
    }

    /** ¿El área escrita es de las que no pasan por SULA (herraje, empaque…)? */
    public static function sinProceso(string $area): bool
    {
        $a = LectorSinIa::llave($area);
        foreach (self::SIN_PROCESO as $s) {
            if (str_contains($a, $s)) {
                return true;
            }
        }

        return false;
    }

    /** Avisos para revisar: piezas sin cantidad o sin medida, contradicciones, áreas no definidas, totales que no cuadran. */
    private static function revisar(array &$r): void
    {
        if ($r['clave'] === '') {
            $r['avisos'][] = 'No se encontró la clave del modelo: escríbela antes de aprobar.';
        }
        foreach ($r['subensambles'] as $s) {
            foreach ($s['piezas'] as $p) {
                $quien = trim(($p['n'] ? "#{$p['n']} " : '').$p['descripcion']);
                if ($p['cantidad'] === null || $p['cantidad'] <= 0) {
                    $r['avisos'][] = "{$quien}: sin cantidad.";
                }
                $sumaHoras = array_diff($p['procesos'], ['SOLDAR']);
                if ($sumaHoras && $p['largo'] === null) {
                    $r['avisos'][] = "{$quien}: pieza sin medida.";
                }
                if (preg_match('/CONTRADIC/i', LectorSinIa::llave($p['notas']))) {
                    $r['avisos'][] = "{$quien}: el plano tiene una contradicción ({$p['notas']}).";
                } elseif (preg_match('/REVISAR/i', $p['notas']) && ! $sumaHoras) {
                    $r['avisos'][] = "{$quien}: {$p['notas']}";
                }
                if (! $p['procesos'] && $p['area'] !== '' && ! self::sinProceso($p['area'])) {
                    $r['avisos'][] = "{$quien}: área no definida (\"{$p['area']}\"). Marca sus áreas a mano.";
                }
                // CANT. TOTAL del PDF contra la cuenta (cantidad × subensambles por mueble × total a producir)
                if ($p['total'] !== null && $p['cantidad'] !== null && (float) $p['total'] != $p['cantidad'] * $s['por_mueble'] * $r['total_producir']) {
                    $r['avisos'][] = "{$quien}: la matriz dice {$p['total']} en total y la cuenta da ".($p['cantidad'] * $s['por_mueble'] * $r['total_producir']).'.';
                }
            }
        }
    }

    // ------------------------------------------------------------------
    // IA (solo si el PDF no trae tabla legible)
    // ------------------------------------------------------------------

    private static function leerConIa(string $texto): array
    {
        $esquema = [
            'clave' => 'string', 'modelo' => 'string', 'subensambles' => 'array',
        ];
        $sistema = 'Lees matrices de corte de muebles metálicos. Regresa SOLO JSON con: clave (2-1-0000-0000), modelo, cliente, '
            .'subensambles: [{nombre, por_mueble (entero), piezas: [{descripcion, material, cantidad (número), largo, ancho, notas, area}]}]. '
            .'Copia los textos tal cual; si un dato no viene, déjalo vacío. No inventes material.';
        try {
            $d = Groq::estructurado(config('sula.ia.modelo'), $sistema, mb_substr($texto, 0, 14000), $esquema, ['paso' => 'MATRIZ']);
        } catch (ErrorIa) {
            return ['subensambles' => []];
        }
        $r = ['clave' => (string) ($d['clave'] ?? ''), 'modelo' => (string) ($d['modelo'] ?? ''), 'cliente' => self::nulo((string) ($d['cliente'] ?? '')),
            'total_producir' => 1, 'subensambles' => [], 'avisos' => ['Leída con IA: revisa todas las piezas antes de aprobar.'], 'metodo' => 'IA'];
        $n = 0;
        foreach ((array) ($d['subensambles'] ?? []) as $s) {
            $piezas = [];
            foreach ((array) ($s['piezas'] ?? []) as $p) {
                $notas = (string) ($p['notas'] ?? '');
                $area = (string) ($p['area'] ?? '');
                $material = self::separarPagina((string) ($p['material'] ?? ''))[0];
                $piezas[] = ['n' => ++$n, 'descripcion' => (string) ($p['descripcion'] ?? ''), 'material' => $material,
                    'cantidad' => is_numeric($p['cantidad'] ?? null) ? $p['cantidad'] + 0 : null,
                    'largo' => self::nulo((string) ($p['largo'] ?? '')), 'ancho' => self::nulo((string) ($p['ancho'] ?? '')),
                    'notas' => $notas, 'pagina' => null, 'area' => $area, 'total' => null, 'procesos' => self::areasDe($area, $notas, $material)];
            }
            $r['subensambles'][] = ['nombre' => (string) ($s['nombre'] ?? 'SUBENSAMBLE'), 'pagina' => null, 'por_mueble' => max(1, (int) ($s['por_mueble'] ?? 1)), 'piezas' => $piezas];
        }
        self::revisar($r);

        return $r;
    }

    // ------------------------------------------------------------------

    public static function totalPiezas(array $r): int
    {
        return array_sum(array_map(fn ($s) => count($s['piezas'] ?? []), $r['subensambles'] ?? []));
    }

    /** Texto de una celda: renglón por renglón, de izquierda a derecha. */
    private static function texto(array $palabras): string
    {
        if (! $palabras) {
            return '';
        }

        return trim(implode(' ', array_map(fn ($l) => self::unir($l['palabras']), LectorSinIa::lineas($palabras))));
    }

    private static function unir(array $palabras): string
    {
        return trim(implode(' ', array_map(fn ($w) => $w['t'], $palabras)));
    }

    private static function nulo(?string $s): ?string
    {
        $s = trim((string) $s);

        return $s === '' || $s === '—' || $s === '-' ? null : $s;
    }
}
