<?php

namespace App\Pedidos;

use App\Ia\ErrorIa;
use App\Ia\Groq;
use App\Support\Fechas;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Lee el PDF de un pedido SULA (v0.7 §3.5). Portado de SULA-MOB src/app/api/parse-pdf/route.ts:
 *   1. plantilla-original (GRUPO AVANT CIM) y 2. plantilla-watts (WATTS SUSTENTABLES): mismo encabezado,
 *      partidas "cantidad · clave · unidad · descripción · precio · importe".
 *   3. plantilla-3: "unidad · cantidad · precio · importe · clave · descripción".
 *   4. ia: respaldo con Groq solo si 1–3 no sacan partidas; manda el TEXTO y descarta claves que no estén en el texto.
 * Aquí el texto sale de `pdftotext -layout` (en SULA-MOB salía de pdf-parse): cada partida queda en su renglón.
 *
 * Regresa: numero, cliente, cliente_final, fecha, entrega (Y-m-d o null), referencia, elaborado_por, observaciones,
 *          partidas [{cantidad, clave, unidad, descripcion}], metodo, avisos.
 */
final class LectorPedido
{
    private const UNIDAD = '(Pieza|Piezas|Pza|Pzas|Juego|Metro|Kg|Litro|Servicio)';

    private const CLAVE = '(\d+(?:-\d+){2,})';

    private const FIN = '/^\s*(Subtotal|IVA|Total|Descuento|Moneda|Condici|Importe|Observaciones|\*)/i';

    public static function leerPdf(string $ruta): array
    {
        $r = Process::timeout(60)->run(['pdftotext', '-layout', $ruta, '-']);
        if ($r->failed()) {
            throw new RuntimeException('No se pudo leer el PDF del pedido (¿está dañado?).');
        }
        $texto = $r->output();
        if (mb_strlen(trim($texto)) < 20) {
            throw new RuntimeException('El PDF no trae texto: parece una imagen escaneada. Pide el PDF original del pedido.');
        }
        $pedido = self::leerTexto($texto);
        if ($pedido['partidas'] || ! config('sula.groq.api_key')) {
            return $pedido;
        }

        return self::leerConIa($texto, $pedido);
    }

    /** El lector sin IA (las pruebas le pasan textos inventados). */
    public static function leerTexto(string $texto): array
    {
        $texto = str_replace(["\r\n", "\r", "\f"], ["\n", "\n", "\n"], $texto);
        $lineas = explode("\n", $texto);
        $limpias = array_values(array_filter(array_map('trim', $lineas), fn ($l) => $l !== ''));

        $p = ['numero' => '', 'cliente' => '', 'cliente_final' => null, 'fecha' => null, 'entrega' => null, 'referencia' => '',
            'elaborado_por' => '', 'observaciones' => null, 'partidas' => [], 'metodo' => 'plantilla-original', 'avisos' => []];

        // ── Emisor: el primer renglón (GRUPO AVANT CIM o WATTS SUSTENTABLES) ──
        $emisor = $limpias[0] ?? '';
        if (preg_match('/WATTS\s+SUSTENTABLES/i', $emisor)) {
            $p['metodo'] = 'plantilla-watts';
        }

        // ── Número de pedido ──
        if (preg_match('/(?:No\.?\s*(?:de\s+)?)?Pedido:?\s*(?:No\.?\s*)?(\d{1,6})\b/i', $texto, $m)) {
            $p['numero'] = $m[1];
        } elseif (preg_match('/Elaborado\s+por:?\s{2,}(\d{1,6})\s*$/mi', $texto, $m)) {
            $p['numero'] = $m[1];
        } else {
            foreach ($limpias as $l) {
                if (preg_match('/^\d{1,6}$/', $l)) {
                    $p['numero'] = $l;
                    break;
                }
                if (preg_match('/^'.self::CLAVE.'/', $l) || preg_match('/^[\d,]+\.\d{2}\s/', $l)) {
                    break;   // ya empezaron las partidas
                }
            }
        }
        if ($p['numero'] !== '' && strlen($p['numero']) < 4) {
            $p['numero'] = str_pad($p['numero'], 4, '0', STR_PAD_LEFT);   // "2" → "0002", como en la explosión de SULA
        }

        // ── Elaborado por y cliente (el renglón de empresa que va debajo del nombre) ──
        foreach ($lineas as $i => $l) {
            if (! preg_match('/Elaborado\s+por:?/i', $l)) {
                continue;
            }
            $abajo = [];
            for ($k = $i + 1; $k < count($lineas) && count($abajo) < 4; $k++) {
                $t = self::primeraCelda($lineas[$k]);
                if ($t !== '') {
                    $abajo[] = $t;
                }
            }
            $abajo = array_values(array_filter($abajo, fn ($t) => ! preg_match('/^\d{4}-\d{2}-\d{2}|^\d{1,6}$|Fecha|Referencia/i', $t)));
            $p['elaborado_por'] = $abajo[0] ?? '';
            if (isset($abajo[1]) && ! preg_match('/\b(PESOS|D[OÓ]LARES|M\.N\.)\b/i', $abajo[1])) {
                $p['cliente'] = $abajo[1];
            }
            break;
        }
        if ($p['cliente'] === '' && preg_match('/Cliente:?\s*([A-ZÁÉÍÓÚÑ][^\n]{2,}?)(?:\s{2,}|$)/mu', $texto, $m)) {
            $p['cliente'] = trim($m[1]);
        }
        if ($p['cliente'] === '' && $emisor !== '' && ! preg_match('/^\d/', $emisor)) {
            $p['cliente'] = $emisor;
        }

        // ── Fechas: 2026-10-21 13:20 = fecha del pedido; "Fecha de Entrega:" = entrega (también 03/12/2026 = 3 dic) ──
        $fecha = '(\d{4}-\d{2}-\d{2}|\d{1,2}\/\d{1,2}\/\d{2,4})';
        if (preg_match("/{$fecha}\s+\d{1,2}:\d{2}/", $texto, $m) || preg_match("/Fecha:?\s*{$fecha}/i", $texto, $m)) {
            $p['fecha'] = Fechas::leer($m[1])?->toDateString();
        }
        if (preg_match("/Fecha\s+de\s+Entrega:?[ \t]*{$fecha}/i", $texto, $m)
            || preg_match("/Fecha\s+de\s+Entrega:?\s*\n\s*{$fecha}/i", $texto, $m)
            || preg_match("/{$fecha}[ \t]*\n\s*Fecha\s+de\s+Entrega/i", $texto, $m)
            || preg_match("/Entrega:?\s*{$fecha}/i", $texto, $m)) {
            $p['entrega'] = Fechas::leer($m[1])?->toDateString();
        }
        if ($p['fecha'] === null && preg_match_all('/\b(\d{4}-\d{2}-\d{2})\b/', $texto, $todas)) {
            // Sin hora: la primera fecha que no sea la de entrega
            foreach ($todas[1] as $f) {
                if (($d = Fechas::leer($f)?->toDateString()) && $d !== $p['entrega']) {
                    $p['fecha'] = $d;
                    break;
                }
            }
        }

        // ── Referencia / Sucursal: lo que va en el renglón de abajo (o junto a la etiqueta) ──
        foreach ($lineas as $i => $l) {
            if (! preg_match('/Referencia\s*\/?\s*Sucursal:?\s*(.*)$/i', $l, $m)) {
                continue;
            }
            $junto = trim($m[1]);
            if ($junto !== '') {
                $p['referencia'] = $junto;
            } else {
                for ($k = $i + 1; $k < count($lineas); $k++) {
                    if (trim($lineas[$k]) !== '') {
                        $t = trim($lineas[$k]);
                        if (! preg_match('/^[\d,]+\.\d{2}\s|Fecha|Elaborado|Pedido|Subtotal/i', $t)) {
                            $p['referencia'] = preg_split('/\s{3,}/', $t)[0];
                        }
                        break;
                    }
                }
            }
            break;
        }

        // ── Partidas ──
        $reB = '/^\s*([\d,]+(?:\.\d+)?)\s+'.self::CLAVE.'\s+'.self::UNIDAD.'\s+(.+?)(?:\s+[\d,]+\.\d{2}){0,2}\s*$/i';   // original / watts
        $reA = '/^\s*'.self::UNIDAD.'\s+([\d,]+(?:\.\d+)?)\s+[\d,]+\.\d{2}\s+[\d,]+\.\d{2}\s+'.self::CLAVE.'\s+(.+?)\s*$/i';  // plantilla 3
        $reC = '/^\s*([\d,]+(?:\.\d+)?)\s+'.self::UNIDAD.'\s+'.self::CLAVE.'\s+(.+?)(?:\s+[\d,]+\.\d{2}){0,2}\s*$/i';     // plantilla 3, otro orden
        $ultima = null;
        $columna = 0;
        $vacias = 0;
        foreach ($lineas as $l) {
            if (preg_match($reB, $l, $m)) {
                [$cant, $clave, $unidad, $desc] = [$m[1], $m[2], $m[3], $m[4]];
            } elseif (preg_match($reA, $l, $m)) {
                [$unidad, $cant, $clave, $desc] = [$m[1], $m[2], $m[3], $m[4]];
                $p['metodo'] = 'plantilla-3';
            } elseif (preg_match($reC, $l, $m)) {
                [$cant, $unidad, $clave, $desc] = [$m[1], $m[2], $m[3], $m[4]];
                $p['metodo'] = 'plantilla-3';
            } else {
                // Descripción que sigue en el renglón de abajo (alineada con la columna de descripción)
                $t = trim($l);
                if ($t === '') {
                    $vacias++;

                    continue;
                }
                if ($ultima !== null && $vacias < 2 && ! preg_match(self::FIN, $t) && ! preg_match('/^[\d,]+\.\d{2}$/', $t)
                    && strlen($l) - strlen(ltrim($l)) >= $columna - 2 && ! preg_match('/Referencia|Elaborado|Fecha|P[áa]gina\s+\d/i', $t)) {
                    $p['partidas'][$ultima]['descripcion'] .= ' '.preg_split('/\s{3,}/', $t)[0];
                } else {
                    $ultima = null;
                }
                $vacias = 0;

                continue;
            }
            $vacias = 0;
            $cantidad = (int) round((float) str_replace(',', '', $cant));
            if ($cantidad <= 0) {
                $p['avisos'][] = "Se descartó la partida {$clave}: cantidad en cero.";
                $ultima = null;

                continue;
            }
            $desc = preg_split('/\s{3,}/', trim($desc))[0];
            $p['partidas'][] = ['cantidad' => $cantidad, 'clave' => $clave, 'unidad' => ucfirst(mb_strtolower($unidad)), 'descripcion' => trim($desc)];
            $ultima = count($p['partidas']) - 1;
            $columna = (int) mb_strpos($l, $desc);
        }
        foreach ($p['partidas'] as &$x) {
            $x['descripcion'] = trim(preg_replace('/\s+/', ' ', $x['descripcion']));
        }
        unset($x);

        if ($p['numero'] === '') {
            $p['avisos'][] = 'No se encontró el número de pedido: escríbelo.';
        }
        if ($p['entrega'] === null) {
            $p['avisos'][] = 'No se encontró la fecha de entrega: el pedido queda "Sin fecha" hasta que la escribas.';
        }

        return $p;
    }

    /** Respaldo con Groq: solo el texto; se descartan claves que no aparezcan en el PDF. */
    private static function leerConIa(string $texto, array $base): array
    {
        $sistema = 'Lees pedidos de muebles en PDF (ya convertidos a texto). Regresa SOLO JSON: '
            .'{"numero_pedido": "", "cliente": "", "fecha": "AAAA-MM-DD", "fecha_entrega": "AAAA-MM-DD", "referencia_sucursal": "", '
            .'"elaborado_por": "", "partidas": [{"cantidad": 1, "clave": "2-1-0000-0000", "unidad": "Pieza", "descripcion": ""}]}. '
            .'Las fechas dd/mm/aaaa son día/mes/año. Copia las claves tal cual. Si un dato no viene, déjalo vacío.';
        try {
            $d = Groq::estructurado(config('sula.ia.modelo'), $sistema, mb_substr($texto, 0, 12000),
                ['numero_pedido' => 'string?', 'partidas' => 'array'], ['paso' => 'PEDIDO']);
        } catch (ErrorIa $e) {
            $base['avisos'][] = 'No se pudieron leer las partidas (tampoco con IA: '.$e->getMessage().').';

            return $base;
        }
        $descartadas = 0;
        $partidas = [];
        foreach ((array) $d['partidas'] as $x) {
            $clave = trim((string) ($x['clave'] ?? ''));
            $cant = (int) round((float) ($x['cantidad'] ?? 0));
            if ($clave === '' || $cant <= 0 || ! str_contains($texto, $clave)) {
                $descartadas++;

                continue;
            }
            $partidas[] = ['cantidad' => $cant, 'clave' => $clave, 'unidad' => (string) ($x['unidad'] ?? 'Pieza'), 'descripcion' => trim((string) ($x['descripcion'] ?? ''))];
        }
        $r = $base;
        $r['partidas'] = $partidas;
        $r['metodo'] = 'ia';
        $r['numero'] = $base['numero'] ?: preg_replace('/\D/', '', (string) ($d['numero_pedido'] ?? ''));
        $r['entrega'] ??= Fechas::leer($d['fecha_entrega'] ?? null)?->toDateString();
        $r['fecha'] ??= Fechas::leer($d['fecha'] ?? null)?->toDateString();
        $r['referencia'] = $base['referencia'] ?: (string) ($d['referencia_sucursal'] ?? '');
        $r['avisos'] = array_values(array_filter($base['avisos'], fn ($a) => ! str_contains($a, 'fecha de entrega') || $r['entrega'] === null));
        array_unshift($r['avisos'], 'Plantilla nueva leída con IA. Revisa cada partida antes de liberar.');
        if ($descartadas) {
            $r['avisos'][] = "Se descartaron {$descartadas} partida(s) que la IA regresó con una clave que no está en el PDF o con datos inválidos.";
        }

        return $r;
    }

    /** Lo que hay a la izquierda de un renglón con columnas (antes de 3 espacios seguidos). */
    private static function primeraCelda(string $linea): string
    {
        return trim(preg_split('/\s{3,}/', trim($linea))[0] ?? '');
    }
}
