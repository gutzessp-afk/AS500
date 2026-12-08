<?php

namespace App\Matriz;

use RuntimeException;
use ZipArchive;

/**
 * Escritor mínimo de .xlsx (Office Open XML) con ZipArchive, sin dependencias:
 * varias hojas, anchos de columna, panel congelado, celdas combinadas, fórmulas y un juego fijo de estilos.
 * (PhpSpreadsheet pide la extensión gd, que este servidor no tiene.)
 *
 * Celda: valor simple (string|int|float|null) o ['v' => valor, 's' => estilo, 'f' => 'SUM(A1:A3)'].
 * Con 'f' y 'v' numérico se guarda la fórmula y su resultado ya calculado.
 */
final class LibroXlsx
{
    /** Estilos disponibles (índice en styles.xml). */
    public const NORMAL = 0;

    public const NEGRITA = 1;

    public const CABECERA = 2;

    public const MODELO = 3;

    public const SUBENSAMBLE = 4;

    public const X = 5;

    public const NUMERO = 6;

    public const TITULO = 7;

    public const TOTAL = 8;

    public const ROJO = 9;

    public const GRIS = 10;

    private array $hojas = [];

    /**
     * @param  array<int, array<int, mixed>>  $filas  filas (desde la 1) → columnas (desde la 1)
     * @param  array<int, float>  $anchos  columna → ancho
     * @param  array<string>  $combinadas  ['A1:D1']
     * @param  string|null  $congelar  celda arriba-izquierda de lo que se mueve, ej. 'A3'
     */
    public function hoja(string $nombre, array $filas, array $anchos = [], array $combinadas = [], ?string $congelar = null): self
    {
        $this->hojas[] = ['nombre' => mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $nombre), 0, 31), 'filas' => $filas, 'anchos' => $anchos, 'combinadas' => $combinadas, 'congelar' => $congelar];

        return $this;
    }

    public function guardar(string $ruta): void
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el Excel.');
        }
        $n = count($this->hojas);
        $tipos = '';
        $rels = '';
        $lista = '';
        foreach ($this->hojas as $i => $h) {
            $k = $i + 1;
            $tipos .= '<Override PartName="/xl/worksheets/sheet'.$k.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels .= '<Relationship Id="rId'.$k.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$k.'.xml"/>';
            $lista .= '<sheet name="'.self::e($h['nombre']).'" sheetId="'.$k.'" r:id="rId'.$k.'"/>';
            $zip->addFromString("xl/worksheets/sheet{$k}.xml", $this->hojaXml($h));
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$tipos.'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$lista.'</sheets><calcPr calcId="191029" fullCalcOnLoad="1"/></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', self::estilos());
        $zip->close();
    }

    /** 1 → A, 27 → AA */
    public static function columna(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m).$s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    private function hojaXml(array $h): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">';
        $x .= '<sheetViews><sheetView workbookViewId="0">';
        if ($h['congelar'] && preg_match('/^([A-Z]+)(\d+)$/', $h['congelar'], $m)) {
            $fila = (int) $m[2] - 1;
            $x .= '<pane ySplit="'.$fila.'" topLeftCell="'.$h['congelar'].'" activePane="bottomLeft" state="frozen"/>';
        }
        $x .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/>';
        if ($h['anchos']) {
            $x .= '<cols>';
            foreach ($h['anchos'] as $c => $w) {
                $x .= '<col min="'.$c.'" max="'.$c.'" width="'.$w.'" customWidth="1"/>';
            }
            $x .= '</cols>';
        }
        $x .= '<sheetData>';
        ksort($h['filas']);
        foreach ($h['filas'] as $r => $celdas) {
            $x .= '<row r="'.$r.'">';
            ksort($celdas);
            foreach ($celdas as $c => $celda) {
                $ref = self::columna($c).$r;
                $v = is_array($celda) ? ($celda['v'] ?? null) : $celda;
                $s = is_array($celda) ? ($celda['s'] ?? 0) : 0;
                $f = is_array($celda) ? ($celda['f'] ?? null) : null;
                if ($f !== null) {
                    // Con 'v' numérico se guarda también el resultado ya calculado: se ve igual aunque no se recalcule
                    $cache = is_int($v) || is_float($v) ? '<v>'.$v.'</v>' : '';
                    $x .= '<c r="'.$ref.'" s="'.$s.'"><f>'.self::e($f).'</f>'.$cache.'</c>';
                } elseif ($v === null || $v === '') {
                    $x .= $s ? '<c r="'.$ref.'" s="'.$s.'"/>' : '';
                } elseif (is_int($v) || is_float($v) || (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v) && ! preg_match('/^0\d/', $v))) {
                    $x .= '<c r="'.$ref.'" s="'.$s.'"><v>'.$v.'</v></c>';
                } else {
                    $x .= '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.self::e((string) $v).'</t></is></c>';
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if ($h['combinadas']) {
            $x .= '<mergeCells count="'.count($h['combinadas']).'">';
            foreach ($h['combinadas'] as $rango) {
                $x .= '<mergeCell ref="'.$rango.'"/>';
            }
            $x .= '</mergeCells>';
        }

        return $x.'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/><pageSetup orientation="landscape"/></worksheet>';
    }

    private static function estilos(): string
    {
        // fuentes: 0 normal · 1 negrita · 2 negrita blanca · 3 negrita roja · 4 negrita 14
        $fuentes = '<fonts count="5">'
            .'<font><sz val="10"/><name val="Arial"/></font>'
            .'<font><b/><sz val="10"/><name val="Arial"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Arial"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFD7141A"/><name val="Arial"/></font>'
            .'<font><b/><sz val="14"/><name val="Arial"/></font></fonts>';
        // rellenos: 0 y 1 obligatorios · 2 negro · 3 gris · 4 rojo · 5 rosa
        $relleno = fn ($rgb) => '<fill><patternFill patternType="solid"><fgColor rgb="'.$rgb.'"/><bgColor indexed="64"/></patternFill></fill>';
        $rellenos = '<fills count="6"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .$relleno('FF1D1D1B').$relleno('FFF0F0ED').$relleno('FFD7141A').$relleno('FFFDECEC').'</fills>';
        $bordes = '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left style="thin"><color rgb="FFE2E2DE"/></left><right style="thin"><color rgb="FFE2E2DE"/></right><top style="thin"><color rgb="FFE2E2DE"/></top><bottom style="thin"><color rgb="FFE2E2DE"/></bottom><diagonal/></border></borders>';
        $xf = fn ($font, $fill, $border, $centro = false, $num = 0) => '<xf numFmtId="'.$num.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.$border.'" applyFont="1" applyFill="1" applyBorder="1"'
            .($num ? ' applyNumberFormat="1"' : '').($centro ? ' applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>' : '><alignment vertical="center"/></xf>');
        $celdas = '<cellXfs count="11">'
            .$xf(0, 0, 1)            // 0 NORMAL
            .$xf(1, 0, 1)            // 1 NEGRITA
            .$xf(2, 2, 1, true)      // 2 CABECERA
            .$xf(3, 5, 1)            // 3 MODELO
            .$xf(1, 3, 1)            // 4 SUBENSAMBLE
            .$xf(1, 0, 1, true)      // 5 X
            .$xf(0, 0, 1, false, 4)  // 6 NUMERO  #,##0.00
            .$xf(4, 0, 0)            // 7 TITULO
            .$xf(2, 4, 1, true)      // 8 TOTAL
            .$xf(3, 0, 1)            // 9 ROJO
            .$xf(1, 3, 1, true)      // 10 GRIS centrado
            .'</cellXfs>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$fuentes.$rellenos.$bordes.'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'.$celdas.'</styleSheet>';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
