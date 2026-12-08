<?php

namespace App\Ia;

use App\Models\IaLlamada;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente mínimo de Groq (API compatible con OpenAI).
 *
 *  - Pide la respuesta en JSON ("json_object") y la regresa ya decodificada.
 *  - ESPERA ANTES DE CHOCAR: Groq dice en cada respuesta cuántos tokens te quedan en el
 *    minuto (x-ratelimit-remaining-tokens) y en cuánto se rellenan (x-ratelimit-reset-tokens).
 *    Si la siguiente llamada no cabe, se espera ese tiempo en lugar de recibir un 429.
 *  - Si aun así llega un 429 (límite por minuto), espera lo que indique y reintenta (hasta 8 veces).
 *  - Si el 429 es del límite POR DÍA, para de inmediato con un mensaje claro (esperar no sirve).
 *  - Avisa a la pantalla mientras espera ("Esperando el límite de Groq…"), así se ve que sigue vivo.
 *  - Registra cada llamada en ia_llamadas (tokens, tiempo, error).
 *
 * La API key y los modelos vienen del .env; los modelos de Groq cambian seguido,
 * por eso NO están escritos en el código.
 */
class Groq
{
    private const URL = 'https://api.groq.com/openai/v1/chat/completions';

    private const INTENTOS = 8;

    /** Nunca esperar más de esto de un jalón (segundos). */
    private const ESPERA_MAXIMA = 90;

    /**
     * Lo último que Groq dijo de tu cupo, por modelo: ['restantes' => 4200, 'lleno_en' => microtime].
     * Vive mientras dure el proceso (un despiece completo corre en un solo proceso de la cola).
     */
    private static array $cupo = [];

    /**
     * @param  string  $sistema  instrucciones fijas
     * @param  string  $usuario  el texto a analizar
     * @param  string[]  $imagenes  JPEGs en base64 (solo modelos con visión)
     * @param  array  $bitacora  ['despiece_id' => …, 'paso' => 'TEXTO', 'paginas' => '1-3']
     * @param  callable|null  $avisar  fn(string $mensaje): se llama cuando hay que esperar
     */
    public static function json(string $modelo, string $sistema, string $usuario, array $imagenes = [], array $bitacora = [], ?callable $avisar = null): array
    {
        $clave = config('sula.groq.api_key');
        if (! $clave) {
            throw new ErrorIa('Falta GROQ_API_KEY en el .env.');
        }
        $avisar ??= fn (string $m) => null;

        $mensajes = [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $usuario]];
        if ($imagenes) {
            // Mensaje "multimodal": texto + imágenes en data URL.
            // Algunos modelos de visión no aceptan mensaje de sistema junto con imágenes,
            // por eso las instrucciones van pegadas al inicio del texto.
            $contenido = [['type' => 'text', 'text' => $sistema."\n\n".$usuario]];
            foreach ($imagenes as $img) {
                $contenido[] = ['type' => 'image_url', 'image_url' => ['url' => 'data:image/jpeg;base64,'.$img]];
            }
            $mensajes = [['role' => 'user', 'content' => $contenido]];
        }

        // Lo máximo que puede contestar. Ojo: Groq lo cuenta contra tu límite de tokens por minuto.
        $maxTokens = (int) ($imagenes ? config('sula.groq.max_tokens_vision', 2000) : config('sula.groq.max_tokens', 3000));
        $cuerpo = [
            'model' => $modelo,
            'temperature' => 0.1,   // bajo = respuestas más consistentes, menos "creativas"
            'max_tokens' => $maxTokens,
            'response_format' => ['type' => 'json_object'],
            'messages' => $mensajes,
        ];
        // Solo modelos que "piensan" (gpt-oss, qwen3): low = piensa menos, contesta más rápido y gasta menos.
        // Vacío = no se manda (otros modelos lo rechazan).
        if ($esfuerzo = config('sula.groq.razonamiento')) {
            $cuerpo['reasoning_effort'] = $esfuerzo;
        }

        $estimado = self::estimarTokens($sistema.$usuario, $maxTokens, count($imagenes));

        $ultimoError = 'sin respuesta';
        for ($intento = 1; $intento <= self::INTENTOS; $intento++) {
            self::esperarCupo($modelo, $estimado, $avisar);

            $inicio = hrtime(true);
            try {
                $r = Http::withToken($clave)->acceptJson()->timeout(180)->post(self::URL, $cuerpo);
            } catch (ConnectionException $e) {
                $ultimoError = 'No hay conexión con Groq: '.$e->getMessage();
                self::registrar($bitacora, $modelo, $inicio, false, $ultimoError);
                $avisar("Sin conexión con Groq, reintentando ({$intento} de ".self::INTENTOS.')…');
                sleep(3 * $intento);

                continue;
            }

            self::anotarCupo($modelo, $r);

            // 429 = te pasaste del límite
            if ($r->status() === 429) {
                $mensaje = (string) ($r->json('error.message') ?? '');
                if (self::esLimiteDiario($mensaje)) {
                    self::registrar($bitacora, $modelo, $inicio, false, 'Límite DIARIO de Groq: '.$mensaje);
                    throw new ErrorIa("Se acabó el límite DIARIO de Groq para {$modelo}. Intenta mañana, "
                        .'cambia GROQ_MODELO_TEXTO a otro modelo o pasa al plan de pago de Groq.');
                }
                $espera = (int) ceil(self::segundos($r->header('retry-after')));
                $espera = min(self::ESPERA_MAXIMA, max(2, $espera ?: 10 * $intento));
                $ultimoError = "Límite de Groq alcanzado (429), se esperó {$espera}s";
                self::registrar($bitacora, $modelo, $inicio, false, $ultimoError);
                $avisar("Esperando el límite por minuto de Groq ({$espera} s · intento {$intento} de ".self::INTENTOS.')…');
                sleep($espera);

                continue;
            }

            // 400 json_validate_failed = el modelo escribió JSON roto (o se cortó): se vuelve a intentar
            if ($r->status() === 400 && $r->json('error.code') === 'json_validate_failed') {
                $ultimoError = 'La IA escribió un JSON inválido (¿se cortó? sube GROQ_MAX_TOKENS)';
                self::registrar($bitacora, $modelo, $inicio, false, $ultimoError);

                continue;
            }

            if ($r->failed()) {
                $mensaje = $r->json('error.message') ?? $r->body();
                self::registrar($bitacora, $modelo, $inicio, false, "HTTP {$r->status()}: $mensaje");
                // 413 = la petición es más grande de lo que permite tu plan
                $pista = $r->status() === 413 ? ' (la petición es muy grande para tu plan de Groq: baja PLANOS_CARACTERES_POR_LOTE o PLANOS_IMAGENES_POR_LOTE)' : '';
                throw new ErrorIa("Groq respondió {$r->status()}: $mensaje$pista");
            }

            $texto = $r->json('choices.0.message.content') ?? '';
            $datos = json_decode(self::sinMarkdown($texto), true);
            self::registrar($bitacora, $modelo, $inicio, is_array($datos), is_array($datos) ? null : 'JSON inválido',
                (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0));

            if (is_array($datos)) {
                return $datos;
            }
            $ultimoError = 'La IA no regresó un JSON válido';
        }

        throw new ErrorIa('Groq no respondió bien después de '.self::INTENTOS." intentos: $ultimoError");
    }

    /**
     * Respuesta estructurada (v0.7 §4.2) para matrices, pedidos y procesos: pide JSON y lo valida contra un esquema
     * sencillo (llave → 'string' | 'array' | 'number' | 'integer' | 'boolean'; con '?' al final es opcional).
     *   - JSON inválido o que no cumple el esquema → reintenta 1 vez y luego ErrorIa.
     *   - 429 → espera lo que diga retry-after y reintenta; máximo 3 intentos. Límite diario → ErrorIa de inmediato.
     * Groq recibe TEXTO (lo que saca pdftotext), nunca el PDF.
     */
    public static function estructurado(string $modelo, string $sistema, string $usuario, array $esquema, array $bitacora = []): array
    {
        $clave = config('sula.groq.api_key');
        if (! $clave) {
            throw new ErrorIa('Falta GROQ_API_KEY en el .env.');
        }
        $cuerpo = [
            'model' => $modelo,
            'temperature' => 0.1,
            'max_tokens' => (int) config('sula.groq.max_tokens', 3000),
            'response_format' => ['type' => 'json_object'],
            'messages' => [['role' => 'system', 'content' => $sistema], ['role' => 'user', 'content' => $usuario]],
        ];
        if ($esfuerzo = config('sula.groq.razonamiento')) {
            $cuerpo['reasoning_effort'] = $esfuerzo;
        }

        $esperas = 0;     // 429 atendidos
        $invalidos = 0;   // respuestas que no sirvieron
        while (true) {
            $inicio = hrtime(true);
            try {
                $r = Http::withToken($clave)->acceptJson()->timeout(120)->post(self::URL, $cuerpo);
            } catch (ConnectionException $e) {
                self::registrar($bitacora, $modelo, $inicio, false, 'Sin conexión: '.$e->getMessage());
                throw new ErrorIa('No hay conexión con Groq.');
            }

            if ($r->status() === 429) {
                $mensaje = (string) ($r->json('error.message') ?? '');
                if (self::esLimiteDiario($mensaje)) {
                    self::registrar($bitacora, $modelo, $inicio, false, 'Límite DIARIO de Groq: '.$mensaje);
                    throw new ErrorIa("Se acabó el límite DIARIO de Groq para {$modelo}. Intenta mañana.");
                }
                self::registrar($bitacora, $modelo, $inicio, false, 'Límite de Groq (429)');
                if (++$esperas >= 3) {
                    throw new ErrorIa('Groq sigue ocupado (429) después de 3 intentos. Intenta en un minuto.');
                }
                $espera = (int) ceil(self::segundos($r->header('retry-after')));
                self::dormir(min(self::ESPERA_MAXIMA, max(1, $espera ?: 5 * $esperas)));

                continue;
            }

            if ($r->failed() && ! ($r->status() === 400 && $r->json('error.code') === 'json_validate_failed')) {
                $mensaje = $r->json('error.message') ?? $r->body();
                self::registrar($bitacora, $modelo, $inicio, false, "HTTP {$r->status()}: $mensaje");
                throw new ErrorIa("Groq respondió {$r->status()}: $mensaje");
            }

            $datos = $r->successful() ? json_decode(self::sinMarkdown((string) ($r->json('choices.0.message.content') ?? '')), true) : null;
            $falla = is_array($datos) ? self::validar($datos, $esquema) : 'JSON inválido';
            self::registrar($bitacora, $modelo, $inicio, $falla === null, $falla,
                (int) $r->json('usage.prompt_tokens', 0), (int) $r->json('usage.completion_tokens', 0));
            if ($falla === null) {
                return $datos;
            }
            if (++$invalidos >= 2) {
                throw new ErrorIa("La IA no regresó lo que se pidió ({$falla}).");
            }
        }
    }

    /** null si cumple; si no, qué falló. */
    public static function validar(array $datos, array $esquema): ?string
    {
        foreach ($esquema as $llave => $tipo) {
            $opcional = str_ends_with($tipo, '?');
            $tipo = rtrim($tipo, '?');
            if (! array_key_exists($llave, $datos) || $datos[$llave] === null) {
                if ($opcional) {
                    continue;
                }

                return "falta {$llave}";
            }
            $v = $datos[$llave];
            $ok = match ($tipo) {
                'string' => is_string($v) || is_numeric($v),
                'array' => is_array($v),
                'number' => is_numeric($v),
                'integer' => is_int($v) || (is_string($v) && ctype_digit($v)),
                'boolean' => is_bool($v),
                default => true,
            };
            if (! $ok) {
                return "{$llave} no es {$tipo}";
            }
        }

        return null;
    }

    /** Se puede apagar en pruebas (Groq::$dormir = fn () => null). */
    public static ?\Closure $dormir = null;

    private static function dormir(int $segundos): void
    {
        self::$dormir ? (self::$dormir)($segundos) : sleep($segundos);
    }

    // ---------------- Cupo por minuto ----------------

    /**
     * Cuántos tokens va a "apartar" la llamada: lo que se manda (≈ 1 token cada 3.5 letras),
     * más la respuesta máxima, más ~800 por imagen. Es aproximado: sirve para no chocar.
     */
    public static function estimarTokens(string $texto, int $maxTokens, int $imagenes = 0): int
    {
        return (int) ceil(mb_strlen($texto) / 3.5) + $maxTokens + $imagenes * 800;
    }

    /** Guarda lo que Groq dijo del cupo en los encabezados de la respuesta. */
    private static function anotarCupo(string $modelo, Response $r): void
    {
        $restantes = $r->header('x-ratelimit-remaining-tokens');
        if ($restantes === '' || ! is_numeric($restantes)) {
            return;
        }
        self::$cupo[$modelo] = [
            'restantes' => (int) $restantes,
            'lleno_en' => microtime(true) + self::segundos($r->header('x-ratelimit-reset-tokens')),
        ];
    }

    /** Si la llamada no cabe en lo que queda del minuto, espera a que se rellene. */
    private static function esperarCupo(string $modelo, int $estimado, callable $avisar): void
    {
        $c = self::$cupo[$modelo] ?? null;
        if (! $c || $c['restantes'] >= $estimado) {
            return;
        }
        $espera = (int) ceil($c['lleno_en'] - microtime(true));
        unset(self::$cupo[$modelo]);   // después de esperar, el cupo ya se rellenó
        if ($espera <= 0) {
            return;
        }
        $espera = min(self::ESPERA_MAXIMA, $espera);
        $avisar("Esperando que se libere el límite de Groq ({$espera} s)…");
        sleep($espera);
    }

    /**
     * Convierte los tiempos que manda Groq a segundos:
     * "12" → 12 · "7.66s" → 7.66 · "2m59.56s" → 179.56 · "143ms" → 0.143 · "1h2m" → 3720
     */
    public static function segundos(?string $t): float
    {
        $t = trim((string) $t);
        if ($t === '') {
            return 0.0;
        }
        if (is_numeric($t)) {
            return (float) $t;
        }
        // "ms" va antes que "m" para que 143ms no se lea como 143 minutos
        preg_match_all('/(\d+(?:\.\d+)?)(ms|h|m|s)/', $t, $partes, PREG_SET_ORDER);
        $total = 0.0;
        foreach ($partes as [, $numero, $unidad]) {
            $total += (float) $numero * ['ms' => 0.001, 's' => 1, 'm' => 60, 'h' => 3600][$unidad];
        }

        return $total;
    }

    /** ¿El 429 es por el límite del DÍA (TPD/RPD)? Ahí esperar segundos no sirve. */
    public static function esLimiteDiario(string $mensaje): bool
    {
        return (bool) preg_match('/per day|\(TPD\)|\(RPD\)/i', $mensaje);
    }

    // ---------------- Utilidades ----------------

    /** Algunos modelos envuelven el JSON en ```json … ``` aunque se les pida que no. */
    public static function sinMarkdown(string $texto): string
    {
        $texto = trim($texto);
        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/s', $texto, $m)) {
            return $m[1];
        }

        return $texto;
    }

    private static function registrar(array $b, string $modelo, int $inicio, bool $ok, ?string $error, int $entrada = 0, int $salida = 0): void
    {
        // La bitácora nunca debe tumbar la lectura (p. ej. pruebas sin base)
        rescue(fn () => IaLlamada::create([
            'despiece_id' => $b['despiece_id'] ?? null,
            'paso' => $b['paso'] ?? 'OTRO',
            'paginas' => $b['paginas'] ?? null,
            'modelo' => $modelo,
            'tokens_entrada' => $entrada,
            'tokens_salida' => $salida,
            'milisegundos' => (int) ((hrtime(true) - $inicio) / 1_000_000),
            'ok' => $ok,
            'error' => $error,
        ]), report: false);
    }
}
