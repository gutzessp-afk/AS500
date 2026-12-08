<?php

namespace App\Matriz;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/** Lector mínimo de .xlsx (valores de la primera hoja) con ZipArchive + SimpleXML, sin dependencias. */
final class LectorXlsx
{
    /** @return array<int, array<int, string>> fila (desde 1) → columna (desde 1) → texto */
    public static function filas(string $ruta): array
    {
        $zip = new ZipArchive;
        if ($zip->open($ruta) !== true) {
            throw new RuntimeException("No se pudo abrir {$ruta} como Excel (.xlsx).");
        }
        $compartidos = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (self::xml($xml)->si as $si) {
                $compartidos[] = self::textoDe($si);
            }
        }
        $hoja = self::primeraHoja($zip);
        $datos = $zip->getFromName($hoja);
        $zip->close();
        if ($datos === false) {
            throw new RuntimeException('El Excel no trae hojas.');
        }

        $filas = [];
        foreach (self::xml($datos)->sheetData->row as $row) {
            foreach ($row->c as $c) {
                if (! preg_match('/^([A-Z]+)(\d+)$/', (string) $c['r'], $m)) {
                    continue;
                }
                $tipo = (string) $c['t'];
                $valor = match ($tipo) {
                    's' => $compartidos[(int) $c->v] ?? '',
                    'inlineStr' => self::textoDe($c->is),
                    default => (string) $c->v,
                };
                if (trim($valor) !== '') {
                    $filas[(int) $m[2]][self::numero($m[1])] = trim($valor);
                }
            }
        }
        ksort($filas);

        return $filas;
    }

    /** "A" → 1 · "AB" → 28 */
    public static function numero(string $letras): int
    {
        $n = 0;
        foreach (str_split($letras) as $l) {
            $n = $n * 26 + (ord($l) - 64);
        }

        return $n;
    }

    private static function primeraHoja(ZipArchive $zip): string
    {
        $libro = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($libro !== false && $rels !== false) {
            $l = self::xml($libro);
            $primera = $l->sheets->sheet[0] ?? null;
            $id = $primera ? (string) $primera->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] : null;
            foreach (self::xml($rels)->Relationship as $r) {
                if ((string) $r['Id'] === $id) {
                    $t = ltrim((string) $r['Target'], '/');

                    return str_starts_with($t, 'xl/') ? $t : 'xl/'.$t;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function textoDe(?SimpleXMLElement $nodo): string
    {
        if (! $nodo) {
            return '';
        }
        if (isset($nodo->t)) {
            return (string) $nodo->t;
        }
        $s = '';
        foreach ($nodo->r as $r) {
            $s .= (string) $r->t;
        }

        return $s;
    }

    private static function xml(string $s): SimpleXMLElement
    {
        return new SimpleXMLElement($s, LIBXML_NONET | LIBXML_COMPACT);
    }
}
