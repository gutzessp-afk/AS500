<?php

namespace App\Support;

use App\Inventario\FlujoInventario;
use App\Matriz\CalculoMatriz;
use App\Models\Despiece;
use App\Models\Evento;
use App\Models\MatrizCorte;
use App\Models\Plano;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Todas las consultas del Inicio (y de la barra superior) en un solo lugar.
 * Devuelve arreglos listos para las vistas.
 *
 * Si un módulo todavía no existe en la base (por ejemplo, la tabla de matrices antes de migrar la Parte A),
 * regresa datos vacíos: la tarjeta muestra un estado vacío amable, nunca un error.
 */
class Tablero
{
    /** Estados de una matriz que cuentan como "activa" (en el piso). */
    public const ACTIVAS = ['EMITIDA', 'SURTIDA'];

    /** Segundos que vive en caché cada indicador (Inicio, barra superior, Matriz corte). */
    public const SEGUNDOS = 60;

    private static ?array $tablas = null;

    /** ¿Existe la tabla? Una sola consulta por hora para todas (antes: una por tabla en cada petición). */
    public static function hay(string $tabla): bool
    {
        self::$tablas ??= Cache::remember('tablero:tablas', 3600, fn () => array_fill_keys(
            DB::getDriverName() === 'pgsql'
                ? DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all()
                : array_map(fn ($t) => $t['name'], Schema::getTables()),
            true,
        ));
        if (! isset(self::$tablas[$tabla]) && Schema::hasTable($tabla)) {
            // Tabla nueva (alguien acaba de migrar): se vuelve a leer la lista la próxima vez
            Cache::forget('tablero:tablas');
            self::$tablas[$tabla] = true;
        }

        return self::$tablas[$tabla] ?? false;
    }

    /**
     * Guarda el resultado 60 s en la caché (archivo). Las llaves llevan una "versión":
     * olvidar() la sube y así todos los indicadores se recalculan de inmediato.
     */
    public static function recordar(string $clave, \Closure $calcular, int $segundos = self::SEGUNDOS): mixed
    {
        $version = Cache::get('tablero:version', 0);

        return Cache::remember("tablero:{$version}:{$clave}", $segundos, $calcular);
    }

    /**
     * Borra los indicadores en caché (al guardar, emitir, surtir, mover inventario, aprobar…).
     * Con una transacción abierta se borra dos veces: ahora y al confirmarla (así no se queda en caché
     * lo que otra petición haya calculado con los datos de antes mientras la transacción no terminaba).
     */
    public static function olvidar(): void
    {
        $subir = function () {
            Cache::forever('tablero:version', Cache::get('tablero:version', 0) + 1);
            self::$tablas = null;
        };
        $subir();   // ya: esta misma petición ve lo que acaba de escribir
        if (DB::transactionLevel() > 0) {
            DB::afterCommit($subir);   // y otra vez al confirmar, por si otra petición guardó datos viejos mientras tanto
        }
    }

    // ------------------------------------------------------------------
    // v0.7: Inicio simple, menú del usuario y lista de pedidos
    // ------------------------------------------------------------------

    /**
     * Los 3 números del Inicio (v0.7 §3.5), en UNA consulta:
     * pedidos en producción (y cuántos atrasados), horas pendientes de los pedidos en producción y matrices por revisar.
     */
    public static function inicio(): array
    {
        return self::recordar('v07:inicio', function () {
            $hayPedidos = self::hay('pedidos');
            $hayMatrices = self::hay('matrices_ingenieria');
            if (! $hayPedidos && ! $hayMatrices) {
                return ['produccion' => 0, 'atrasados' => 0, 'horas' => 0.0, 'turnos' => 0.0, 'por_revisar' => 0];
            }
            $partes = [];
            $valores = [];
            if ($hayPedidos) {
                $partes[] = "(SELECT count(*) FROM pedidos WHERE estado = 'LIBERADO') AS produccion";
                $partes[] = "(SELECT count(*) FROM pedidos WHERE estado = 'LIBERADO' AND entrega IS NOT NULL AND entrega < ?) AS atrasados";
                $partes[] = "(SELECT coalesce(sum(horas), 0) FROM pedidos WHERE estado = 'LIBERADO') AS horas";
                $valores[] = today()->toDateString();
            }
            if ($hayMatrices) {
                $partes[] = "(SELECT count(*) FROM matrices_ingenieria WHERE estado IN ('BORRADOR', 'EN_REVISION')) AS por_revisar";
            }
            $r = DB::selectOne('SELECT '.implode(', ', $partes), $valores);
            $horas = round((float) ($r->horas ?? 0), 2);

            return [
                'produccion' => (int) ($r->produccion ?? 0),
                'atrasados' => (int) ($r->atrasados ?? 0),
                'horas' => $horas,
                'turnos' => CalculoMatriz::turnos($horas),
                'por_revisar' => (int) ($r->por_revisar ?? 0),
            ];
        });
    }

    /** "IA este mes" del menú del usuario: llamadas a Groq, cuántas fallaron y planos leídos sin IA. */
    public static function iaDelMes(): array
    {
        return self::recordar('v07:ia', function () {
            $desde = now()->startOfMonth()->toDateTimeString();
            $r = DB::selectOne(<<<'SQL'
                SELECT (SELECT count(*) FROM ia_llamadas WHERE creado_en >= ?) AS llamadas,
                       (SELECT count(*) FROM ia_llamadas WHERE creado_en >= ? AND NOT ok) AS fallidas,
                       (SELECT count(*) FROM despieces WHERE creado_en >= ? AND origen = 'LECTOR') AS sin_ia
                SQL, [$desde, $desde, $desde]);

            return ['llamadas' => (int) $r->llamadas, 'fallidas' => (int) $r->fallidas, 'sin_ia' => (int) $r->sin_ia];
        });
    }

    // ------------------------------------------------------------------
    // Barra superior
    // ------------------------------------------------------------------

    /** Cuadrito de matrices activas, punto rojo de la campana y "Lectura sin IA" del menú de ajustes. */
    public static function barra(): array
    {
        return self::recordar('barra', function () {
            $hayMatrices = self::hay('matrices_corte');
            $desde = now()->startOfMonth()->toDateTimeString();
            // Todo en una sola consulta: matrices activas/atrasadas, despieces del mes y tokens de IA
            $matrices = $hayMatrices
                ? "(SELECT count(*) FROM matrices_corte WHERE estado IN ('EMITIDA', 'SURTIDA')) AS activas,
                   (SELECT count(*) FROM matrices_corte WHERE estado IN ('EMITIDA', 'SURTIDA') AND entrega IS NOT NULL AND entrega < ?) AS atrasadas,"
                : '';
            $r = DB::selectOne("SELECT {$matrices}
                       (SELECT count(*) FROM despieces WHERE creado_en >= ? AND origen = 'LECTOR') AS sin_ia,
                       (SELECT count(*) FROM despieces WHERE creado_en >= ? AND origen IN ('IA', 'LECTOR')) AS total,
                       (SELECT coalesce(sum(tokens_entrada + tokens_salida), 0) FROM ia_llamadas WHERE creado_en >= ?) AS tokens",
                [...($hayMatrices ? [today()->toDateString()] : []), $desde, $desde, $desde]);

            return [
                'activas' => $hayMatrices ? (int) $r->activas : null,
                'atrasadas' => $hayMatrices ? (int) $r->atrasadas : 0,
                'lector' => ['sin_ia' => (int) $r->sin_ia, 'total' => (int) $r->total, 'tokens' => (int) $r->tokens],
            ];
        });
    }

    /** Despieces de este mes leídos sin IA (origen LECTOR) contra el total, y tokens de IA del mes. */
    public static function lecturaSinIa(): array
    {
        $desde = now()->startOfMonth()->toDateTimeString();
        // Una sola consulta (antes eran tres)
        $r = DB::selectOne(<<<'SQL'
            SELECT count(*) FILTER (WHERE origen = 'LECTOR') AS sin_ia,
                   count(*) AS total,
                   (SELECT coalesce(sum(tokens_entrada + tokens_salida), 0) FROM ia_llamadas WHERE creado_en >= ?) AS tokens
            FROM despieces
            WHERE creado_en >= ? AND origen IN ('IA', 'LECTOR')
            SQL, [$desde, $desde]);

        return ['sin_ia' => (int) $r->sin_ia, 'total' => (int) $r->total, 'tokens' => (int) $r->tokens];
    }

    /** Las matrices atrasadas (id, folio, nombre, entrega), en caché 60 s. */
    public static function listaAtrasadas(): array
    {
        return self::recordar('atrasadas', fn () => self::hay('matrices_corte')
            ? self::atrasadas()->orderBy('entrega')->get(['id', 'folio', 'nombre', 'entrega'])->map(fn ($m) => (array) $m)->all()
            : []);
    }

    /** Matrices activas cuya entrega ya pasó. */
    public static function atrasadas()
    {
        return DB::table('matrices_corte')->whereIn('estado', self::ACTIVAS)->whereNotNull('entrega')->where('entrega', '<', today()->toDateString());
    }

    // ------------------------------------------------------------------
    // Tarjetas grandes
    // ------------------------------------------------------------------

    /** Planos con despiece aprobado / planos activos. */
    public static function planos(): array
    {
        return self::recordar('planos', function () {
            // Los cinco números en una sola consulta (antes eran cinco)
            $r = DB::selectOne(<<<'SQL'
                SELECT count(*) AS activos,
                       count(*) FILTER (WHERE EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'APROBADO')) AS aprobados,
                       count(*) FILTER (WHERE EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado <> 'ERROR')) AS con_despiece,
                       count(*) FILTER (WHERE NOT EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'APROBADO')
                                          AND EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'BORRADOR')) AS revision,
                       (SELECT count(*) FROM despieces WHERE estado = 'APROBADO' AND aprobado_en >= ?) AS semana
                FROM planos p
                WHERE p.activo
                SQL, [now()->startOfWeek()->toDateTimeString()]);

            return array_map('intval', (array) $r);
        });
    }

    /** Horas de proceso por mes (matrices emitidas, surtidas o cerradas), últimos 6 meses. */
    public static function horasPorMes(): array
    {
        return self::recordar('horas', function () {
            $meses = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = CarbonImmutable::now()->startOfMonth()->subMonths($i);
                $meses[$m->format('Y-m')] = ['etiqueta' => ucfirst(rtrim($m->locale('es')->isoFormat('MMM'), '.')), 'valor' => 0.0];
            }
            if (self::hay('matrices_corte')) {
                foreach (self::matricesDelPiso(CarbonImmutable::now()->startOfMonth()->subMonths(5)) as $m) {
                    $clave = CarbonImmutable::parse($m->programada_para ?? $m->emitida_en)->format('Y-m');
                    if (isset($meses[$clave])) {
                        $meses[$clave]['valor'] += (float) ($m->contenido['tiempos']['total_horas'] ?? 0);
                    }
                }
            }
            $lista = array_values($meses);
            $actual = end($lista)['valor'];
            $anterior = $lista[count($lista) - 2]['valor'];

            return [
                'meses' => $lista,
                'actual' => $actual,
                'cambio' => $anterior > 0 ? round(($actual - $anterior) * 100 / $anterior, 1) : null,
                'mes_anterior' => CarbonImmutable::now()->subMonthNoOverflow()->locale('es')->isoFormat('MMMM'),
            ];
        });
    }

    /** Avance de piezas de las matrices activas: hechas / a producir, y acumulado por día (últimos 14 días). */
    public static function avance(): array
    {
        return self::recordar('avance', function () {
            $vacio = ['hechas' => 0, 'producir' => 0, 'pct' => 0, 'semana' => 0, 'dias' => []];
            if (! self::hay('matriz_avance')) {
                return $vacio;
            }
            $activas = MatrizCorte::whereIn('estado', self::ACTIVAS)->get();
            if ($activas->isEmpty()) {
                return $vacio;
            }
            $producir = (float) $activas->sum(fn ($m) => (float) ($m->contenido['indicadores']['piezas'] ?? 0));
            $hechas = (float) DB::table('matriz_avance')->whereIn('matriz_id', $activas->pluck('id'))->sum('hechas');

            // Piezas hechas por día, a partir del journal (cada cambio de "hechas" deja un evento)
            $desde = today()->subDays(13);
            $porDia = [];
            $eventos = Evento::where('tabla', 'matriz_avance')->where('ocurrido_en', '>=', $desde->toDateTimeString())->get(['ocurrido_en', 'antes', 'despues']);
            foreach ($eventos as $e) {
                $delta = (float) ($e->despues['hechas'] ?? 0) - (float) ($e->antes['hechas'] ?? 0);
                $dia = $e->ocurrido_en->toDateString();
                $porDia[$dia] = ($porDia[$dia] ?? 0) + $delta;
            }
            $hechoAntes = $hechas - array_sum($porDia);
            $dias = [];
            $acumulado = $hechoAntes;
            for ($i = 13; $i >= 0; $i--) {
                $acumulado += $porDia[today()->subDays($i)->toDateString()] ?? 0;
                $dias[] = max(0, $acumulado);
            }
            $semana = array_sum(array_filter($porDia, fn ($d) => $d >= now()->startOfWeek()->toDateString(), ARRAY_FILTER_USE_KEY));

            return [
                'hechas' => $hechas,
                'producir' => $producir,
                'pct' => $producir > 0 ? round($hechas * 100 / $producir) : 0,
                'semana' => $producir > 0 ? round($semana * 100 / $producir) : 0,
                'dias' => $dias,
            ];
        });
    }

    /** Lámina y tubo en almacén: hojas totales, bajo mínimo y los 3 materiales más cerca de su mínimo. */
    public static function almacen(): array
    {
        return self::recordar('almacen', function () {
            $vacio = ['existe' => false, 'hojas' => 0, 'barras' => 0, 'bajo_minimo' => 0, 'materiales' => []];
            if (! self::hay('inventario_movimientos')) {
                return $vacio;
            }
            $filas = FlujoInventario::existencias();
            $materiales = $filas->sortBy(fn ($f) => $f['minimo'] > 0 ? $f['existencia'] / $f['minimo'] : 999 + (float) $f['existencia'])->take(3)
                ->map(fn ($f) => [
                    'nombre' => $f['corto'],
                    'texto' => $f['presentacion_texto'].($f['falta_presentaciones'] > 0 ? ' · faltan '.$f['falta_presentaciones'] : ''),
                    'bajo' => $f['estado'] !== 'OK',
                    'id' => $f['material_id'],
                ])->values()->all();

            return [
                'existe' => true,
                'hojas' => (int) $filas->where('es_lamina', true)->sum('presentaciones'),
                'barras' => (int) $filas->where('es_lamina', false)->sum('presentaciones'),
                'bajo_minimo' => $filas->where('estado', '!=', 'OK')->count(),
                'materiales' => $materiales,
            ];
        });
    }

    // ------------------------------------------------------------------
    // Panel negro: producción en curso
    // ------------------------------------------------------------------

    /**
     * Matrices para el panel negro, con lo que pinta cada renglón y su detalle.
     *
     * @param  string  $pestana  todas · surtir (EMITIDA) · produccion (SURTIDA) · borrador · atrasadas
     */
    public static function matrices(string $pestana = 'todas', ?string $cliente = null, ?string $estado = null, ?string $mes = null, ?string $buscar = null): array
    {
        return self::recordar('matrices:'.md5(json_encode([$pestana, $cliente, $estado, $mes, $buscar])), function () use ($pestana, $cliente, $estado, $mes, $buscar) {
            if (! self::hay('matrices_corte')) {
                return ['existe' => false, 'lista' => [], 'total' => 0, 'conteos' => []];
            }
            $base = MatrizCorte::query()->where('estado', '<>', 'CANCELADA');
            // Los cinco contadores de las pestañas en una sola consulta
            $c = DB::table('matrices_corte')->selectRaw(<<<'SQL'
                count(*) FILTER (WHERE estado IN ('BORRADOR', 'EMITIDA', 'SURTIDA')) AS todas,
                count(*) FILTER (WHERE estado = 'BORRADOR') AS borrador,
                count(*) FILTER (WHERE estado = 'EMITIDA') AS surtir,
                count(*) FILTER (WHERE estado = 'SURTIDA') AS produccion,
                count(*) FILTER (WHERE estado IN ('EMITIDA', 'SURTIDA') AND entrega IS NOT NULL AND entrega < ?) AS atrasadas
                SQL, [today()->toDateString()])->first();
            $conteos = array_map('intval', (array) $c);

            $q = clone $base;
            match ($pestana) {
                'borrador' => $q->where('estado', 'BORRADOR'),
                'surtir' => $q->where('estado', 'EMITIDA'),
                'produccion' => $q->where('estado', 'SURTIDA'),
                'atrasadas' => $q->whereIn('estado', self::ACTIVAS)->whereNotNull('entrega')->where('entrega', '<', today()->toDateString()),
                'cerradas' => $q->where('estado', 'CERRADA'),
                default => $q->whereIn('estado', ['BORRADOR', 'EMITIDA', 'SURTIDA']),
            };
            if ($cliente) {
                $q->where('cliente', $cliente);
            }
            if ($estado) {
                $q->where('estado', $estado);
            }
            if ($mes && preg_match('/^\d{4}-\d{2}$/', $mes)) {
                $inicio = CarbonImmutable::parse($mes.'-01');
                $q->where(fn ($w) => $w->whereBetween('entrega', [$inicio->toDateString(), $inicio->endOfMonth()->toDateString()])
                    ->orWhereBetween('programada_para', [$inicio->toDateString(), $inicio->endOfMonth()->toDateString()]));
            }
            if ($buscar = trim((string) $buscar)) {
                $q->where(fn ($w) => $w->where('folio', 'ilike', "%{$buscar}%")->orWhere('proyecto', 'ilike', "%{$buscar}%")
                    ->orWhere('nombre', 'ilike', "%{$buscar}%")->orWhere('pedido', 'ilike', "%{$buscar}%"));
            }
            $paraContar = clone $q;
            $lista = $q->orderByRaw("CASE estado WHEN 'EMITIDA' THEN 0 WHEN 'SURTIDA' THEN 1 WHEN 'BORRADOR' THEN 2 ELSE 3 END")
                ->orderByRaw('entrega IS NULL, entrega')->orderByDesc('id')->limit(30)->get()
                ->map(fn (MatrizCorte $m) => self::renglon($m))->all();
            // El total solo cuesta otra consulta si la lista se llenó (más de 30)
            $total = count($lista) < 30 ? count($lista) : $paraContar->count();

            return ['existe' => true, 'lista' => $lista, 'total' => $total, 'conteos' => $conteos];
        });
    }

    /** Lo que se pinta de una matriz en la lista y en el detalle rojo. */
    public static function renglon(MatrizCorte $m): array
    {
        $r = $m->resumen();   // la foto si está emitida; si es borrador, calculada en vivo
        $tiempos = $r['tiempos'] ?? ['por_proceso' => [], 'total_horas' => '0'];
        $areas = collect($tiempos['por_proceso'] ?? [])
            ->map(fn ($t, $clave) => $t + ['clave' => $clave])
            ->filter(fn ($t) => (float) $t['piezas'] > 0)
            ->sortByDesc(fn ($t) => [(float) ($t['horas'] ?? 0), (float) $t['piezas']])->values();
        $dias = $m->entrega ? (int) today()->diffInDays($m->entrega, false) : null;
        $nombre = $m->cliente ?: $m->nombre;

        return [
            'id' => $m->id,
            'folio' => $m->folio ?? 'Borrador',
            'nombre' => $m->nombre,
            'cliente' => $m->cliente,
            'proyecto' => $m->proyecto,
            'iniciales' => mb_strtoupper(mb_substr(preg_replace('/[^\pL]/u', '', $nombre), 0, 2)) ?: 'MC',
            'estado' => $m->estado,
            'entrega' => $m->entrega,
            'entrega_texto' => $dias === null ? 'sin fecha de entrega' : ($dias < 0 ? 'atrasada '.abs($dias).' d' : ($dias === 0 ? 'entrega hoy' : "entrega en {$dias} días")),
            'atrasada' => $dias !== null && $dias < 0 && in_array($m->estado, self::ACTIVAS, true),
            'horas' => (float) ($tiempos['total_horas'] ?? 0),
            'muebles' => (int) ($r['indicadores']['muebles'] ?? 0),
            'piezas' => (float) ($r['indicadores']['piezas'] ?? 0),
            'modelos' => (int) ($r['ficha']['modelos_con_cantidad'] ?? 0),
            'modelos_total' => (int) ($r['ficha']['modelos_total'] ?? 0),
            'areas' => $areas->take(3)->all(),
            'otras_areas' => $areas->slice(3)->pluck('nombre')->all(),
            'responsable' => $m->emitida_por ?: config('sula.usuario'),
        ];
    }

    /** Clientes que aparecen en las matrices (para el filtro). */
    public static function clientes(): array
    {
        return self::recordar('clientes', function () {
            return self::hay('matrices_corte')
                ? DB::table('matrices_corte')->whereNotNull('cliente')->distinct()->orderBy('cliente')->pluck('cliente')->all()
                : [];
        });
    }

    // ------------------------------------------------------------------
    // Carga de trabajo por proceso
    // ------------------------------------------------------------------

    /** Horas por día y proceso: 6 días hábiles antes de hoy, hoy y los 10 siguientes. */
    public static function carga(): array
    {
        return self::recordar('carga', function () {
            $procesos = self::procesos();
            $dias = [];
            $d = CarbonImmutable::today();
            $antes = [];
            for ($x = $d->subDay(); count($antes) < 6; $x = $x->subDay()) {
                if (! $x->isWeekend()) {
                    array_unshift($antes, $x);
                }
            }
            $despues = [];
            for ($x = $d->addDay(); count($despues) < 10; $x = $x->addDay()) {
                if (! $x->isWeekend()) {
                    $despues[] = $x;
                }
            }
            foreach ([...$antes, $d, ...$despues] as $f) {
                $dias[$f->toDateString()] = [
                    'etiqueta' => ucfirst(mb_substr($f->locale('es')->isoFormat('dd'), 0, 2)).' '.$f->day,
                    'hoy' => $f->isToday(),
                    'futuro' => $f->isFuture(),
                    'horas' => array_fill_keys(array_keys($procesos), 0.0),
                ];
            }
            if (self::hay('matrices_corte')) {
                $rango = [array_key_first($dias), array_key_last($dias)];
                $matrices = MatrizCorte::whereIn('estado', [...self::ACTIVAS, 'CERRADA'])->whereBetween('programada_para', $rango)->get();
                foreach ($matrices as $m) {
                    $dia = $m->programada_para->toDateString();
                    foreach ($m->contenido['tiempos']['por_proceso'] ?? [] as $clave => $t) {
                        if (isset($dias[$dia]['horas'][$clave])) {
                            $dias[$dia]['horas'][$clave] += (float) ($t['horas'] ?? 0);
                        }
                    }
                }
            }

            return ['dias' => array_values($dias), 'procesos' => $procesos];
        });
    }

    /** Catálogo de procesos activos: clave → nombre, color, segundos por pieza. */
    public static function procesos(): array
    {
        return self::recordar('procesos', function () {
            if (! self::hay('procesos')) {
                return [];
            }

            return DB::table('procesos')->where('activo', true)->orderBy('orden')->get()
                ->mapWithKeys(fn ($p) => [$p->clave => ['nombre' => $p->nombre, 'color' => $p->color, 'segundos' => $p->segundos_por_pieza]])->all();
        });
    }

    // ------------------------------------------------------------------
    // Actividad reciente (journal en texto entendible)
    // ------------------------------------------------------------------

    public static function actividad(int $cuantos = 5): array
    {
        return self::recordar('actividad:'.$cuantos, function () use ($cuantos) {
            $tablas = ['despieces', 'matrices_corte', 'inventario_movimientos', 'cotizaciones', 'materiales', 'inventario_retazos', 'procesos'];
            $eventos = Evento::whereIn('tabla', $tablas)->orderByDesc('id')->limit($cuantos * 6)->get();

            $planos = Plano::whereIn('id', $eventos->where('tabla', 'despieces')->map(fn ($e) => ($e->despues ?? $e->antes)['plano_id'] ?? null)->filter()->unique())
                ->pluck('clave', 'id');
            $materiales = DB::table('materiales')->whereIn('id', $eventos->whereIn('tabla', ['inventario_movimientos', 'inventario_retazos'])
                ->map(fn ($e) => ($e->despues ?? [])['material_id'] ?? null)->filter()->unique())->pluck('clave', 'id');

            $lista = [];
            foreach ($eventos as $e) {
                $texto = self::textoEvento($e, $planos, $materiales);
                if ($texto === null) {
                    continue;
                }
                $lista[] = ['texto' => $texto[0], 'icono' => $texto[1], 'usuario' => $e->usuario ?: 'sistema', 'cuando' => $e->ocurrido_en];
                if (count($lista) >= $cuantos) {
                    break;
                }
            }

            return $lista;
        });
    }

    /** [texto, ícono] de un evento, o null si no vale la pena mostrarlo. */
    private static function textoEvento(Evento $e, $planos, $materiales): ?array
    {
        $d = $e->despues ?? [];
        $a = $e->antes ?? [];
        $cambio = fn (string $campo) => ($a[$campo] ?? null) !== ($d[$campo] ?? null);

        switch ($e->tabla) {
            case 'despieces':
                $clave = $planos[$d['plano_id'] ?? $a['plano_id'] ?? 0] ?? 'un plano';
                if ($e->operacion === 'INSERT') {
                    return match ($d['origen'] ?? '') {
                        'LECTOR' => ["Despiece de {$clave} leído sin IA", 'ia'],
                        'IA' => ["Leyendo con IA el despiece de {$clave}", 'ia'],
                        'COPIA' => ["Copió el despiece de {$clave}", 'capas'],
                        default => ["Nuevo despiece de {$clave}", 'pdf'],
                    };
                }
                if ($e->operacion === 'UPDATE' && $cambio('estado')) {
                    return match ($d['estado']) {
                        'APROBADO' => ["Aprobó el despiece de {$clave}", 'ok'],
                        'BORRADOR' => ($a['estado'] ?? '') === 'LEYENDO' ? ["La IA terminó el despiece de {$clave}", 'ia'] : null,
                        'ERROR' => ["No se pudo leer {$clave}", 'alerta'],
                        default => null,
                    };
                }

                return null;
            case 'matrices_corte':
                $nombre = $d['folio'] ?? $d['nombre'] ?? $a['nombre'] ?? 'una matriz';
                if ($e->operacion === 'INSERT') {
                    return ["Creó la matriz {$d['nombre']} ({$d['proyecto']})", 'corte'];
                }
                if ($e->operacion === 'UPDATE' && $cambio('estado')) {
                    return match ($d['estado']) {
                        'EMITIDA' => ["Emitió {$nombre}", 'corte'],
                        'SURTIDA' => ["Surtió {$nombre}", 'inventario'],
                        'CERRADA' => ["Cerró {$nombre}", 'ok'],
                        'CANCELADA' => ["Canceló {$nombre}", 'cerrar'],
                        default => null,
                    };
                }

                return null;
            case 'inventario_movimientos':
                $mat = $materiales[$d['material_id'] ?? 0] ?? 'material';
                $cant = Formato::num(abs((float) ($d['cantidad'] ?? 0)));

                return match ($d['tipo'] ?? '') {
                    'ENTRADA' => ["Entrada de {$cant} de {$mat}", 'inventario'],
                    'SALIDA' => ["Salida de {$cant} de {$mat}".(($d['referencia'] ?? null) ? " ({$d['referencia']})" : ''), 'inventario'],
                    'AJUSTE' => ["Ajuste por conteo de {$mat}", 'inventario'],
                    default => null,
                };
            case 'inventario_retazos':
                return $e->operacion === 'INSERT' ? ['Nuevo retazo de '.($materiales[$d['material_id'] ?? 0] ?? 'material'), 'caja'] : null;
            case 'cotizaciones':
                if ($e->operacion === 'INSERT') {
                    return ['Nueva cotización '.($d['folio'] ?? ''), 'cotizacion'];
                }

                return $e->operacion === 'UPDATE' && $cambio('estado') ? ['Cotización '.($d['folio'] ?? '').' → '.mb_strtolower($d['estado']), 'cotizacion'] : null;
            case 'materiales':
                return $e->operacion === 'INSERT' ? ['Nuevo material '.($d['clave'] ?? ''), 'material'] : null;
            case 'procesos':
                return $e->operacion === 'UPDATE' && $cambio('segundos_por_pieza') ? ['Cambió el tiempo de '.($d['nombre'] ?? 'un proceso'), 'reloj'] : null;
        }

        return null;
    }

    // ------------------------------------------------------------------

    /** Matrices que ya pasaron por el piso (emitidas, surtidas o cerradas) desde una fecha. */
    private static function matricesDelPiso(CarbonImmutable $desde)
    {
        return MatrizCorte::whereIn('estado', [...self::ACTIVAS, 'CERRADA'])
            ->where(fn ($q) => $q->where('programada_para', '>=', $desde->toDateString())
                ->orWhere(fn ($w) => $w->whereNull('programada_para')->where('emitida_en', '>=', $desde)))
            ->get(['id', 'programada_para', 'emitida_en', 'contenido']);
    }
}
