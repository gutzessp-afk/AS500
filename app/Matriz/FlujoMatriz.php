<?php

namespace App\Matriz;

use App\Ia\Groq;
use App\Inventario\ErrorInventario;
use App\Inventario\FlujoInventario;
use App\Jobs\LeerPlanoParaMatriz;
use App\Jobs\ProponerProcesosIa;
use App\Models\Despiece;
use App\Models\DespiecePiezaProceso;
use App\Models\InventarioRetazo;
use App\Models\Material;
use App\Models\MatrizAvance;
use App\Models\MatrizCorte;
use App\Models\MatrizModelo;
use App\Models\Plano;
use App\Models\Proceso;
use App\Planos\ErrorDespiece;
use App\Planos\FlujoDespiece;
use App\Support\Journal;
use App\Support\Tablero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas de la Matriz corte (spec §A.6 y §B.4). Todo en transacción y firmado para el journal.
 *
 *   crear → BORRADOR → (cantidades, guardar, procesos, tiempos) → emitir → EMITIDA
 *         → surtir → SURTIDA → (avance) → cerrar → CERRADA
 *   cancelar: desde BORRADOR o EMITIDA
 */
class FlujoMatriz
{
    // ------------------------------------------------------------------
    // Crear
    // ------------------------------------------------------------------

    /**
     * Crea el borrador de un proyecto: un modelo por cada plano activo con despiece APROBADO (cantidad 0).
     *
     * @param  string  $proyecto  prefijo de las claves: 2-1-0071
     * @param  array  $datos  nombre (obligatorio), pedido, cliente, entrega, programada_para, notas
     */
    public static function crear(string $proyecto, array $datos): MatrizCorte
    {
        $proyecto = trim($proyecto);
        $nombre = mb_strtoupper(trim((string) ($datos['nombre'] ?? '')));
        if ($nombre === '') {
            throw new ErrorMatriz('Escribe el nombre de la matriz (ej. CHEDRAUI GLOBAL).');
        }
        if (! preg_match('/^\d-\d-\d{4}$/', $proyecto)) {
            throw new ErrorMatriz('El proyecto es el inicio de las claves de sus planos, por ejemplo 2-1-0071.');
        }
        $info = self::proyecto($proyecto);
        if (! $info['aprobados']) {
            throw new ErrorMatriz("El proyecto {$proyecto} no tiene ningún plano con despiece aprobado. Aprueba al menos uno en Planos.");
        }

        return DB::transaction(function () use ($proyecto, $nombre, $datos, $info) {
            Journal::firmar(config('sula.usuario'));
            $m = MatrizCorte::create([
                'nombre' => $nombre,
                'proyecto' => $proyecto,
                'pedido' => self::texto($datos['pedido'] ?? null),
                'cliente' => self::texto($datos['cliente'] ?? null) ?? $info['cliente'],
                'entrega' => self::fecha($datos['entrega'] ?? null),
                'programada_para' => self::fecha($datos['programada_para'] ?? null),
                'notas' => self::texto($datos['notas'] ?? null),
                'parametros' => config('sula.matriz'),
                'estado' => 'BORRADOR',
            ]);
            foreach ($info['aprobados'] as $i => $a) {
                MatrizModelo::create([
                    'matriz_id' => $m->id, 'plano_id' => $a['plano_id'], 'despiece_id' => $a['despiece_id'],
                    'cantidad' => 0, 'grupo' => $a['grupo'], 'orden' => $i + 1,
                ]);
                self::proponerSiNoTiene(Despiece::find($a['despiece_id']));
            }

            return $m;
        });
    }

    /**
     * Lo que tiene un proyecto: planos con despiece aprobado (uno por clave) y planos que todavía no.
     *
     * @return array{aprobados: array, faltan: array, planos: int, cliente: ?string}
     */
    public static function proyecto(string $proyecto): array
    {
        $planos = Plano::where('activo', true)->where('clave', 'like', $proyecto.'-%')
            ->with('aprobado')->orderBy('clave')->get();
        $porClave = $planos->groupBy('clave');
        $aprobados = [];
        $faltan = [];
        $clientes = [];
        foreach ($porClave as $clave => $grupo) {
            // De varias revisiones con aprobado, la más reciente
            $con = $grupo->filter(fn ($p) => $p->aprobado)->sortByDesc(fn ($p) => [$p->revision, $p->aprobado->aprobado_en])->first();
            if ($con) {
                $d = $con->aprobado;
                $aprobados[] = [
                    'plano_id' => $con->id, 'despiece_id' => $d->id, 'clave' => $clave, 'nombre' => $con->nombre,
                    'descripcion' => $d->datos['plano']['descripcion'] ?? $con->nombre, 'grupo' => self::grupo($con->nombre),
                ];
                if ($c = $d->datos['plano']['cliente'] ?? null) {
                    $clientes[$c] = ($clientes[$c] ?? 0) + 1;
                }
            } else {
                $p = $grupo->sortByDesc('revision')->first();
                $faltan[] = ['plano_id' => $p->id, 'clave' => $clave, 'nombre' => $p->nombre, 'estado' => $p->ultimo?->estado];
            }
        }
        arsort($clientes);

        return ['aprobados' => $aprobados, 'faltan' => $faltan, 'planos' => $porClave->count(), 'cliente' => array_key_first($clientes)];
    }

    /** Proyectos (prefijos 2-1-0071) con cuántos planos y cuántos aprobados, para el buscador de "Nueva matriz". */
    // ------------------------------------------------------------------
    // Catálogo de Drive para "Nueva matriz" (de las tablas carpetas/planos: no llama a Drive)
    // ------------------------------------------------------------------

    /**
     * Todas las carpetas con cuántos planos tienen (contando subcarpetas) y cuántos con despiece aprobado.
     * Una sola consulta, en caché 60 s (Tablero::olvidar() la borra al sincronizar o aprobar).
     *
     * @return array<int, array{id:int, padre_id:?int, nombre:string, ruta:string, planos:int, aprobados:int, hijas:int}>
     */
    public static function carpetasDrive(): array
    {
        return Tablero::recordar('catalogo:carpetas', fn () => collect(DB::select(<<<'SQL'
            SELECT c.id, c.padre_id, c.nombre, c.ruta,
                   count(p.id) AS planos,
                   count(p.id) FILTER (WHERE EXISTS (
                       SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'APROBADO')) AS aprobados,
                   (SELECT count(*) FROM carpetas h WHERE h.padre_id = c.id AND h.activo) AS hijas
            FROM carpetas c
            LEFT JOIN planos p ON p.activo AND (p.carpeta = c.ruta OR left(p.carpeta, length(c.ruta) + 1) = c.ruta || '/')
            WHERE c.activo
            GROUP BY c.id
            ORDER BY c.nombre
            SQL))->map(fn ($c) => [
            'id' => (int) $c->id, 'padre_id' => $c->padre_id !== null ? (int) $c->padre_id : null,
            'nombre' => $c->nombre, 'ruta' => $c->ruta,
            'planos' => (int) $c->planos, 'aprobados' => (int) $c->aprobados, 'hijas' => (int) $c->hijas,
        ])->keyBy('id')->all());
    }

    /**
     * Lo que pinta el catálogo: carpetas de la carpeta abierta (o las que coinciden con la búsqueda)
     * y sus planos (o los que coinciden), con su despiece aprobado si lo tienen.
     * La búsqueda filtra carpetas (nombre o ruta) y claves/nombres de plano a la vez; cada palabra por separado.
     *
     * @return array{carpetas: array, planos: array, hay_mas: bool, camino: array}
     */
    public static function catalogoDrive(?int $carpetaId, string $buscar = '', int $limite = 50): array
    {
        $todas = self::carpetasDrive();
        $palabras = array_values(array_filter(preg_split('/\s+/', mb_strtolower(trim($buscar)))));

        if ($palabras) {
            $carpetas = array_values(array_filter($todas, function ($c) use ($palabras) {
                $texto = mb_strtolower($c['ruta']);
                foreach ($palabras as $w) {
                    if (! str_contains($texto, $w)) {
                        return false;
                    }
                }

                return true;
            }));
        } else {
            $carpetas = array_values(array_filter($todas, fn ($c) => $c['padre_id'] === $carpetaId));
        }

        $q = Plano::query()->where('activo', true)
            ->select(['id', 'clave', 'nombre', 'revision', 'carpeta', 'carpeta_id']);
        if ($palabras) {
            foreach ($palabras as $w) {
                $t = '%'.$w.'%';
                $q->where(fn ($x) => $x->where('clave', 'ilike', $t)->orWhere('nombre', 'ilike', $t)->orWhere('carpeta', 'ilike', $t));
            }
        } elseif ($carpetaId !== null) {
            $q->where('carpeta_id', $carpetaId);
        } else {
            $q->whereNull('carpeta_id');
        }
        $planos = $q->orderBy('clave')->orderByDesc('revision')->limit($limite + 1)->get();
        $vigentes = ArmadorMatriz::vigentes($planos->take($limite)->pluck('id')->all());

        $camino = [];
        for ($c = $todas[$carpetaId] ?? null, $n = 0; $c && $n < 20; $c = $todas[$c['padre_id']] ?? null, $n++) {
            array_unshift($camino, ['id' => $c['id'], 'nombre' => $c['nombre']]);
        }

        return [
            'carpetas' => $carpetas,
            'planos' => $planos->take($limite)->map(fn (Plano $p) => [
                'id' => $p->id, 'clave' => $p->clave, 'nombre' => $p->nombre, 'revision' => $p->revision, 'carpeta' => $p->carpeta,
                'estado' => $vigentes[$p->id]['estado'],                       // APROBADO · SIN_APROBAR · LEYENDO · ERROR · SIN_DESPIECE
                'version' => $vigentes[$p->id]['contenido']?->version,
            ])->all(),
            'hay_mas' => $planos->count() > $limite,
            'camino' => $camino,
        ];
    }

    /**
     * Crea el borrador con los planos elegidos en el catálogo (pueden ser de distintos prefijos o carpetas).
     * Entran tengan o no despiece: en el borrador cada modelo usa el vigente de su plano (aprobado o el más nuevo);
     * los que no tienen despiece entran con el aviso "Falta leer el despiece". Emitir sí exige todos aprobados.
     *
     * Con $conIa ("Generar con IA"):
     *   - los planos sin despiece se mandan a leer al proceso de fondo (LectorSinIa primero, Groq solo si falta);
     *   - los que ya tienen despiece: procesos por reglas aquí, y Groq en el fondo para las piezas que no se resolvieron.
     *
     * @param  array<int|string, int|string>  $cantidades  plano_id => muebles
     */
    public static function crearConPlanos(array $datos, array $cantidades, bool $conIa = false): MatrizCorte
    {
        $nombre = mb_strtoupper(trim((string) ($datos['nombre'] ?? '')));
        if ($nombre === '') {
            throw new ErrorMatriz('Escribe el nombre de la matriz (ej. CHEDRAUI GLOBAL).');
        }
        if (! $cantidades) {
            throw new ErrorMatriz('Elige al menos un plano del catálogo.');
        }
        $n = [];
        foreach ($cantidades as $id => $c) {
            $n[(int) $id] = self::entero($c === '' || $c === null ? '0' : $c, 'La cantidad de muebles');
        }
        $planos = Plano::whereIn('id', array_keys($n))->where('activo', true)->orderBy('clave')->get();
        if ($planos->count() !== count($n)) {
            throw new ErrorMatriz('Algún plano elegido ya no está activo. Vuelve a elegir.');
        }
        $vigentes = ArmadorMatriz::vigentes($planos->pluck('id')->all());
        if (! $conIa && ! self::modeloSinDespiecePermitido() && collect($vigentes)->contains(fn ($v) => ! $v['contenido'] && ! $v['leyendo'])) {
            throw new ErrorMatriz('Falta correr la migración 2026_12_04_100011 para crear matrices con planos sin despiece. Usa "Generar con IA" o pide que la corran.');
        }

        // Proyecto = el prefijo (2-1-0071) que más se repite; el folio sale de ahí
        $prefijos = $planos->map(fn ($p) => preg_match('/^(\d-\d-\d{4})/', $p->clave, $x) ? $x[1] : null)->filter()->countBy()->sortDesc();
        $proyecto = $prefijos->keys()->first() ?? 'VARIOS';
        $cliente = collect($vigentes)->map(fn ($v) => $v['contenido']?->datos['plano']['cliente'] ?? null)->filter()->countBy()->sortDesc()->keys()->first();

        $leer = [];
        $m = DB::transaction(function () use ($nombre, $datos, $planos, $n, $proyecto, $cliente, $vigentes, $conIa, &$leer) {
            Journal::firmar(config('sula.usuario'));
            $m = MatrizCorte::create([
                'nombre' => $nombre,
                'proyecto' => $proyecto,
                'pedido' => self::texto($datos['pedido'] ?? null),
                'cliente' => self::texto($datos['cliente'] ?? null) ?? $cliente,
                'entrega' => self::fecha($datos['entrega'] ?? null),
                'programada_para' => self::fecha($datos['programada_para'] ?? null),
                'notas' => self::texto($datos['notas'] ?? null),
                'parametros' => config('sula.matriz'),
                'estado' => 'BORRADOR',
            ]);
            foreach ($planos->values() as $i => $p) {
                $v = $vigentes[$p->id];
                $d = $v['contenido'] ?? $v['leyendo'];
                if (! $d && $conIa) {
                    $d = FlujoDespiece::enFila($p);
                    $leer[] = $d->id;
                }
                MatrizModelo::create([
                    'matriz_id' => $m->id, 'plano_id' => $p->id, 'despiece_id' => $d?->id,
                    'cantidad' => $n[$p->id], 'grupo' => self::grupo($p->nombre), 'orden' => $i + 1,
                ]);
                if ($v['contenido']) {
                    self::proponerSiNoTiene($v['contenido']);   // reglas §A.4b: rápido, aquí mismo
                }
            }
            if ($conIa) {
                $m->update(['parametros' => $m->parametros + ['lectura' => ['planos' => count($leer), 'despieces' => $leer, 'desde' => now()->toIso8601String()]]]);
            }

            return $m;
        });

        if ($conIa) {
            // Después de confirmar: el proceso de fondo ya puede ver los despieces en LEYENDO
            foreach ($leer as $id) {
                LeerPlanoParaMatriz::dispatch($id);
            }
            $conDespiece = collect($vigentes)->map(fn ($v) => $v['contenido']?->id)->filter()->values()->all();
            if ($conDespiece && config('sula.groq.api_key')) {
                ProponerProcesosIa::dispatch($conDespiece);
            }
        }

        return $m;
    }

    /** "Leer despiece" desde la matriz: manda a leer el plano al proceso de fondo (sin IA primero). */
    public static function leerPlano(MatrizCorte $m, int $planoId): void
    {
        self::exigir($m, ['BORRADOR'], 'leer despieces');
        $modelo = $m->modelos()->where('plano_id', $planoId)->with('plano')->first() ?? throw new ErrorMatriz('Ese plano no está en la matriz.');
        if ($modelo->plano->despieces()->where('estado', 'LEYENDO')->exists()) {
            throw new ErrorMatriz("{$modelo->plano->clave} ya se está leyendo.");
        }
        $d = FlujoDespiece::enFila($modelo->plano);
        if (! $modelo->despiece_id) {
            $modelo->update(['despiece_id' => $d->id]);
        }
        $lectura = $m->parametros['lectura'] ?? ['planos' => 0, 'despieces' => []];
        $lectura['despieces'][] = $d->id;
        $lectura['planos'] = count(array_unique($lectura['despieces']));
        $m->update(['parametros' => ['lectura' => $lectura] + ($m->parametros ?? [])]);
        LeerPlanoParaMatriz::dispatch($d->id);
        Tablero::olvidar();
    }

    /**
     * "Aprobar todos los revisados": aprueba el despiece EN REVISIÓN de cada plano de la matriz
     * que no tenga avisos en rojo (las mismas reglas que "Aprobar" en el plano).
     *
     * @return array{aprobados: string[], pendientes: array<string, string>}
     */
    public static function aprobarRevisados(MatrizCorte $m): array
    {
        self::exigir($m, ['BORRADOR'], 'aprobar despieces');
        $modelos = $m->modelos()->with('plano')->get();
        $vigentes = ArmadorMatriz::vigentes($modelos->pluck('plano_id')->unique()->values()->all());
        $r = ['aprobados' => [], 'pendientes' => []];
        foreach ($modelos->unique('plano_id') as $mo) {
            $v = $vigentes[$mo->plano_id];
            if ($v['estado'] === 'APROBADO') {
                continue;
            }
            if ($v['estado'] !== 'SIN_APROBAR') {
                $r['pendientes'][$mo->plano->clave] = match ($v['estado']) {
                    'LEYENDO' => 'se está leyendo', 'ERROR' => 'la lectura falló', default => 'falta leer el despiece',
                };

                continue;
            }
            try {
                Journal::firmar(config('sula.usuario'));
                FlujoDespiece::aprobar($v['contenido']);
                $r['aprobados'][] = $mo->plano->clave;
            } catch (ErrorDespiece $e) {
                $r['pendientes'][$mo->plano->clave] = $e->getMessage();
            }
        }
        Tablero::olvidar();

        return $r;
    }

    /** ¿Ya se corrió la migración que deja matriz_modelos.despiece_id en NULL? */
    private static function modeloSinDespiecePermitido(): bool
    {
        return (bool) (collect(Schema::getColumns('matriz_modelos'))->firstWhere('name', 'despiece_id')['nullable'] ?? false);
    }

    /**
     * Groq propone los procesos de las piezas que las reglas (§A.4b) no resolvieron.
     * Solo piezas que se cortan o de material desconocido (los herrajes no llevan procesos).
     * Si Groq falla, no pasa nada: esas piezas se marcan a mano. Devuelve cuántas "X" puso.
     */
    public static function proponerConIa(Despiece $d): int
    {
        if (! config('sula.groq.api_key')) {
            return 0;
        }
        $piezas = $d->piezas()->with('material')->get();
        $con = DespiecePiezaProceso::whereIn('pieza_id', $piezas->pluck('id'))->distinct()->pluck('pieza_id')->flip();
        $faltan = $piezas->reject(fn ($p) => isset($con[$p->id]))->filter(function ($p) {
            $mat = $p->material ? ['categoria' => $p->material->categoria, 'tipo' => $p->material->tipo_calculo, 'descripcion' => $p->material->descripcion, 'calibre' => $p->material->calibre] : null;

            return ArmadorMatriz::clase($mat, (string) $p->material_texto, (string) $p->descripcion) !== 'HERRAJE';
        })->take(80)->values();
        if ($faltan->isEmpty()) {
            return 0;
        }
        $catalogo = Proceso::catalogo();
        $lista = $faltan->map(fn ($p) => [
            'id' => $p->id, 'descripcion' => $p->descripcion, 'material' => $p->material?->descripcion ?? $p->material_texto,
            'largo_mm' => $p->largo_mm, 'ancho_mm' => $p->ancho_mm, 'notas' => $p->notas,
        ])->all();
        $procesos = collect($catalogo)->map(fn ($c, $k) => "{$k} = {$c['nombre']}")->implode('; ');

        try {
            $r = Groq::json(
                config('sula.groq.modelo_texto'),
                'Eres jefe de producción de una fábrica de muebles metálicos para tiendas. Para cada pieza decides en qué áreas se fabrica. '
                ."Áreas posibles (usa SOLO estas claves): {$procesos}. "
                .'Reglas: tubo/PTR/perfil → TUBO; alambrón o varilla → ALAMBRON (y DOBLEZ si se dobla); lámina calibre 11 a 16 o piezas chicas → LASER, '
                .'si no LAMINA; barrenos o perforaciones en lámina → TROQUEL; pestañas, dobleces o "doblar" → DOBLEZ. Madera, vidrio, plástico y tornillería no llevan áreas. '
                .'Responde SOLO JSON: {"piezas":[{"id":123,"procesos":["LAMINA","DOBLEZ"]}]}. Si no sabes, procesos vacío.',
                json_encode(['piezas' => $lista], JSON_UNESCAPED_UNICODE),
                [],
                ['despiece_id' => $d->id, 'paso' => 'PROCESOS'],
            );
        } catch (\Throwable $e) {
            report($e);

            return 0;
        }
        $validos = array_flip(array_keys($catalogo));
        $ids = array_flip($faltan->pluck('id')->all());
        $filas = [];
        foreach ($r['piezas'] ?? [] as $x) {
            if (! isset($ids[(int) ($x['id'] ?? 0)])) {
                continue;
            }
            foreach (array_unique((array) ($x['procesos'] ?? [])) as $clave) {
                $clave = mb_strtoupper(trim((string) $clave));
                if (isset($validos[$clave])) {
                    $filas[] = ['pieza_id' => (int) $x['id'], 'proceso_id' => $catalogo[$clave]['id']];
                }
            }
        }
        if ($filas) {
            DespiecePiezaProceso::query()->insertOrIgnore($filas);
            Tablero::olvidar();
        }

        return count($filas);
    }

    public static function proyectos(string $buscar = '', int $limite = 12): array
    {
        $q = DB::table('planos as p')
            ->where('p.activo', true)
            ->whereRaw("p.clave ~ '^\\d-\\d-\\d{4}-\\d{4}'")
            ->selectRaw('substring(p.clave from 1 for 8) AS proyecto, count(DISTINCT p.clave) AS planos')
            ->selectRaw("count(DISTINCT p.clave) FILTER (WHERE EXISTS (SELECT 1 FROM despieces d WHERE d.plano_id = p.id AND d.estado = 'APROBADO')) AS aprobados")
            ->groupByRaw('substring(p.clave from 1 for 8)');
        if ($buscar = trim($buscar)) {
            $q->whereRaw('substring(p.clave from 1 for 8) LIKE ?', [$buscar.'%']);
        }

        return $q->orderByDesc('aprobados')->orderBy('proyecto')->limit($limite)->get()->map(fn ($r) => (array) $r)->all();
    }

    // ------------------------------------------------------------------
    // Borrador: cantidades, datos, procesos y tiempos
    // ------------------------------------------------------------------

    /** Guarda la cantidad de cada modelo: [modelo_id => entero ≥ 0]. Los modelos del mismo grupo (0007/08) quedan igual. */
    public static function cantidades(MatrizCorte $m, array $porModelo): void
    {
        self::exigir($m, ['BORRADOR'], 'cambiar cantidades');
        DB::transaction(function () use ($m, $porModelo) {
            Journal::firmar(config('sula.usuario'));
            $modelos = $m->modelos()->get()->keyBy('id');
            foreach ($porModelo as $id => $cantidad) {
                if (! isset($modelos[$id])) {
                    continue;
                }
                $n = self::entero($cantidad, 'La cantidad de muebles');
                $grupo = $modelos[$id]->grupo;
                $ids = $grupo ? $modelos->where('grupo', $grupo)->keys()->all() : [$id];
                MatrizModelo::whereIn('id', $ids)->where('cantidad', '<>', $n)->update(['cantidad' => $n]);
            }
            $m->touch();
        });
        $m->recalcular();
    }

    /** Cambia los datos del borrador: nombre, pedido, cliente, entrega, programada_para, notas y parámetros. */
    public static function guardar(MatrizCorte $m, array $datos): void
    {
        self::exigir($m, ['BORRADOR', 'EMITIDA', 'SURTIDA'], 'guardar');
        $cambios = [];
        // Emitida o surtida solo se puede reprogramar (fecha de piso y entrega) y anotar
        $permitidos = $m->esBorrador() ? ['nombre', 'pedido', 'cliente', 'entrega', 'programada_para', 'notas', 'parametros'] : ['entrega', 'programada_para', 'notas'];
        foreach ($permitidos as $campo) {
            if (! array_key_exists($campo, $datos)) {
                continue;
            }
            $cambios[$campo] = match ($campo) {
                'nombre' => mb_strtoupper(trim((string) $datos['nombre'])) ?: throw new ErrorMatriz('El nombre no puede quedar vacío.'),
                'entrega', 'programada_para' => self::fecha($datos[$campo]),
                'parametros' => self::parametros($datos['parametros'], $m->parametros ?? []),
                default => self::texto($datos[$campo]),
            };
        }
        if ($cambios) {
            DB::transaction(function () use ($m, $cambios) {
                Journal::firmar(config('sula.usuario'));
                $m->update($cambios);
            });
            $m->recalcular();
        }
    }

    /** Tiempos estándar propios de esta matriz (solo BORRADOR): [CLAVE => segundos | '' para usar el del catálogo]. */
    public static function tiempos(MatrizCorte $m, array $porProceso): void
    {
        self::exigir($m, ['BORRADOR'], 'cambiar tiempos');
        $catalogo = Proceso::catalogo();
        $propios = [];
        foreach ($porProceso as $clave => $seg) {
            if (! isset($catalogo[$clave]) || $seg === null || trim((string) $seg) === '') {
                continue;
            }
            $v = self::decimal($seg, "El tiempo de {$catalogo[$clave]['nombre']}");
            if ((string) $v !== (string) $catalogo[$clave]['segundos']) {
                $propios[$clave] = $v;
            }
        }
        $p = $m->parametros ?? [];
        $p['tiempos'] = $propios;
        DB::transaction(function () use ($m, $p) {
            Journal::firmar(config('sula.usuario'));
            $m->update(['parametros' => $p]);
        });
        $m->recalcular();
    }

    /**
     * Marca o quita una "X": la pieza (del despiece aprobado) pasa o no por un proceso.
     * Se guarda en la pieza del despiece, así el siguiente pedido del mismo plano ya sale marcado.
     */
    public static function marcar(int $piezaId, string $clave, bool $si, ?MatrizCorte $m = null): void
    {
        if ($m) {
            self::exigir($m, ['BORRADOR'], 'marcar procesos');
        }
        $proceso = Proceso::where('clave', $clave)->first() ?? throw new ErrorMatriz("No existe el proceso {$clave}.");
        DB::transaction(function () use ($piezaId, $proceso, $si) {
            Journal::firmar(config('sula.usuario'));
            if ($si) {
                DespiecePiezaProceso::query()->insertOrIgnore(['pieza_id' => $piezaId, 'proceso_id' => $proceso->id]);
            } else {
                DespiecePiezaProceso::where('pieza_id', $piezaId)->where('proceso_id', $proceso->id)->delete();
            }
        });
        Tablero::olvidar();
        $m?->recalcular();
    }

    /** Propone procesos a todas las piezas de un despiece que no tenga NINGÚN proceso marcado todavía. */
    public static function proponerSiNoTiene(?Despiece $d): int
    {
        if (! $d) {
            return 0;
        }
        $piezas = $d->piezas()->with('material')->get();
        if ($piezas->isEmpty() || DespiecePiezaProceso::whereIn('pieza_id', $piezas->pluck('id'))->exists()) {
            return 0;
        }

        return self::proponer($piezas);
    }

    /** Vuelve a proponer procesos para las piezas dadas que no tengan ninguno. Devuelve cuántas "X" puso. */
    public static function proponer($piezas): int
    {
        $ids = Proceso::where('activo', true)->pluck('id', 'clave');
        $conProcesos = DespiecePiezaProceso::whereIn('pieza_id', $piezas->pluck('id'))->distinct()->pluck('pieza_id')->flip();
        $filas = [];
        foreach ($piezas as $p) {
            if (isset($conProcesos[$p->id])) {
                continue;
            }
            $mat = $p->material ? ['categoria' => $p->material->categoria, 'tipo' => $p->material->tipo_calculo, 'descripcion' => $p->material->descripcion, 'calibre' => $p->material->calibre] : null;
            foreach (TiemposProceso::proponer($p->only(['descripcion', 'notas', 'material_texto', 'largo_mm', 'ancho_mm']), $mat) as $clave) {
                if (isset($ids[$clave])) {
                    $filas[] = ['pieza_id' => $p->id, 'proceso_id' => $ids[$clave]];
                }
            }
        }
        if ($filas) {
            DespiecePiezaProceso::query()->insertOrIgnore($filas);
            Tablero::olvidar();
        }

        return count($filas);
    }

    // ------------------------------------------------------------------
    // Emitir, avance, cancelar
    // ------------------------------------------------------------------

    /** Revisa, asigna folio MC-{proyecto}-{NN}, congela la foto y crea el avance en 0. Aparta los retazos que usa el plan. */
    public static function emitir(MatrizCorte $m): void
    {
        self::exigir($m, ['BORRADOR'], 'emitir');
        if (! $m->modelos()->where('cantidad', '>', 0)->exists()) {
            throw new ErrorMatriz('Pon cuántos muebles van de al menos un modelo.');
        }
        // Todos los modelos que van (cantidad > 0) con despiece APROBADO
        $van = $m->modelos()->where('cantidad', '>', 0)->with('plano:id,clave')->get();
        $vigentes = ArmadorMatriz::vigentes($van->pluck('plano_id')->unique()->values()->all());
        $faltan = $van->filter(fn ($mo) => $vigentes[$mo->plano_id]['estado'] !== 'APROBADO')->pluck('plano.clave')->unique()->values();
        if ($faltan->isNotEmpty()) {
            throw new ErrorMatriz('Para emitir, todos los despieces deben estar aprobados. Faltan '.$faltan->count().': '
                .$faltan->take(8)->implode(', ').($faltan->count() > 8 ? '…' : '').'. Usa "Revisar y aprobar" o "Aprobar todos los revisados".');
        }

        DB::transaction(function () use ($m) {
            Journal::firmar(config('sula.usuario'));
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['matriz:'.$m->proyecto]);
            $m->refresh();
            if (! $m->esBorrador()) {
                throw new ErrorMatriz('Otra persona ya emitió esta matriz.');
            }
            // Retazos: se bloquean los disponibles para que nadie los aparte al mismo tiempo
            $retazos = null;
            if (Tablero::hay('inventario_retazos')) {
                InventarioRetazo::where('estado', 'DISPONIBLE')->lockForUpdate()->get(['id']);
                $retazos = ArmadorMatriz::retazosDisponibles();
            }
            $foto = ArmadorMatriz::armar($m, $retazos);
            $bloqueos = array_values(array_filter($foto['por_confirmar'], fn ($x) => $x['bloquea']));
            if ($bloqueos) {
                $lista = implode('; ', array_map(fn ($x) => trim("{$x['codigo']} {$x['descripcion']}: {$x['aviso']}"), array_slice($bloqueos, 0, 4)));
                throw new ErrorMatriz(count($bloqueos)." pieza(s) por confirmar en materiales que se cortan ({$lista}). Corrígelas en el despiece del plano.");
            }

            $prefijo = "MC-{$m->proyecto}-";
            $ultimo = MatrizCorte::where('folio', 'like', $prefijo.'%')->pluck('folio')
                ->map(fn ($f) => (int) substr($f, strlen($prefijo)))->max() ?? 0;
            $folio = $prefijo.str_pad((string) ($ultimo + 1), 2, '0', STR_PAD_LEFT);
            $foto['ficha']['folio'] = $folio;
            $foto['ficha']['emitida_en'] = now()->toIso8601String();
            $foto['ficha']['emitida_por'] = config('sula.usuario');

            // Cada modelo queda apuntando al despiece aprobado con el que se emitió
            foreach ($foto['arbol'] as $mo) {
                if ($mo['despiece_id']) {
                    MatrizModelo::whereKey($mo['modelo_id'])->update(['despiece_id' => $mo['despiece_id']]);
                }
            }
            $m->update([
                'folio' => $folio, 'estado' => 'EMITIDA', 'contenido' => $foto,
                'cliente' => $m->cliente ?: $foto['ficha']['cliente'],
                'emitida_en' => now(), 'emitida_por' => config('sula.usuario'),
            ]);
            $avance = [];
            foreach (self::piezasDeLaFoto($foto) as $p) {
                $avance[$p['codigo']] = ['matriz_id' => $m->id, 'codigo' => $p['codigo'], 'hechas' => 0];
            }
            foreach (array_chunk(array_values($avance), 500) as $lote) {
                MatrizAvance::insert($lote);
            }
            $usados = collect($foto['plan'])->flatMap(fn ($pl) => $pl['retazos_usados'])->all();
            if ($usados) {
                InventarioRetazo::whereIn('id', $usados)->where('estado', 'DISPONIBLE')->update(['estado' => 'APARTADO', 'matriz_uso_id' => $m->id, 'actualizado_en' => now()]);
            }
        });
    }

    /** Guarda las piezas hechas de un código. No puede pasar de "a producir" ni bajar de 0. */
    public static function avance(MatrizCorte $m, string $codigo, string $hechas): void
    {
        self::exigir($m, ['EMITIDA', 'SURTIDA'], 'registrar avance');
        $pieza = collect(self::piezasDeLaFoto($m->contenido))->firstWhere('codigo', $codigo) ?? throw new ErrorMatriz("La pieza {$codigo} no está en la matriz.");
        $n = self::decimal($hechas === '' ? '0' : $hechas, 'Las piezas hechas', true);
        if (BigDecimal::of($n)->isGreaterThan(BigDecimal::of($pieza['total']))) {
            throw new ErrorMatriz("De {$codigo} solo se producen {$pieza['total']} piezas.");
        }
        DB::transaction(function () use ($m, $codigo, $n) {
            Journal::firmar(config('sula.usuario'));
            MatrizAvance::updateOrCreate(['matriz_id' => $m->id, 'codigo' => $codigo], ['hechas' => $n, 'actualizado_por' => config('sula.usuario')]);
        });
    }

    /** Cancela (motivo obligatorio). Libera los retazos apartados. */
    public static function cancelar(MatrizCorte $m, string $motivo): void
    {
        self::exigir($m, ['BORRADOR', 'EMITIDA'], 'cancelar');
        if (trim($motivo) === '') {
            throw new ErrorMatriz('Escribe por qué se cancela.');
        }
        DB::transaction(function () use ($m, $motivo) {
            Journal::firmar(config('sula.usuario'));
            if (Tablero::hay('inventario_retazos')) {
                InventarioRetazo::where('matriz_uso_id', $m->id)->where('estado', 'APARTADO')->update(['estado' => 'DISPONIBLE', 'matriz_uso_id' => null, 'actualizado_en' => now()]);
            }
            $m->update(['estado' => 'CANCELADA', 'cancelada_motivo' => trim($motivo)]);
        });
    }

    // ------------------------------------------------------------------
    // Parte B: surtir y cerrar contra inventario
    // ------------------------------------------------------------------

    /**
     * Lo que sale del almacén al surtir: barras completas de tubo y hojas completas de lámina (de la foto).
     *
     * @return array<int, array{material_id:int, material:string, presentaciones:int, unidad:string, cantidad:string, existencia:string, es_lamina:bool}>
     */
    public static function porSurtir(MatrizCorte $m): array
    {
        $r = $m->resumen()['resumen'] ?? [];
        $filas = [];
        foreach ([['TUBO', 'barras', false], ['LAMINA', 'hojas', true]] as [$clase, $campo, $esLamina]) {
            foreach ($r[$clase] ?? [] as $f) {
                if (! $f['material_id'] || ! (int) ($f[$campo] ?? 0)) {
                    continue;
                }
                $mat = Material::find($f['material_id']);
                if (! $mat || ! FlujoInventario::controla($mat)) {
                    continue;
                }
                $filas[$mat->id] = [
                    'material_id' => $mat->id, 'material' => $mat->descripcion, 'clave' => $mat->clave,
                    'presentaciones' => (int) $f[$campo], 'presentacion' => $esLamina ? 'hojas' : 'barras',
                    'unidad' => $mat->unidad, 'contenido' => (string) $mat->contenido, 'es_lamina' => $esLamina,
                    'existencia' => FlujoInventario::existencia($mat->id),
                ];
            }
        }

        return $filas;
    }

    /**
     * Surte la matriz: una SALIDA por material (referencia = folio), retazos APARTADO → USADO, estado → SURTIDA.
     * Si algo no alcanza no surte nada y dice qué falta.
     *
     * @param  array<int, int|string>  $presentaciones  material_id → barras u hojas que salen (Almacén puede corregir)
     */
    public static function surtir(MatrizCorte $m, array $presentaciones): void
    {
        self::exigir($m, ['EMITIDA'], 'surtir');
        $filas = self::porSurtir($m);
        DB::transaction(function () use ($m, $filas, $presentaciones) {
            Journal::firmar(config('sula.usuario'));
            $faltan = [];
            foreach ($filas as $id => $f) {
                $n = self::entero($presentaciones[$id] ?? $f['presentaciones'], "La cantidad de {$f['material']}");
                if ($n === 0) {
                    continue;
                }
                $cantidad = (string) BigDecimal::of($f['contenido'])->multipliedBy($n);
                try {
                    FlujoInventario::salida($id, $cantidad, 'SURTIDO_MATRIZ', $m->id, $m->folio);
                } catch (ErrorInventario $e) {
                    $faltan[] = $e->getMessage();
                }
            }
            if ($faltan) {
                throw new ErrorMatriz('No se surtió nada. '.implode(' ', $faltan));
            }
            InventarioRetazo::where('matriz_uso_id', $m->id)->where('estado', 'APARTADO')->update(['estado' => 'USADO', 'actualizado_en' => now()]);
            $m->update(['estado' => 'SURTIDA', 'surtida_en' => now(), 'surtida_por' => config('sula.usuario')]);
        });
    }

    /** Retazos útiles del plan (≥ retazo mínimo) que se proponen al cerrar. */
    public static function retazosDelPlan(MatrizCorte $m): array
    {
        $lista = [];
        foreach ($m->contenido['plan'] ?? [] as $pl) {
            foreach ($pl['barras'] as $i => $b) {
                if ($b['sobrante_tipo'] === 'RETAZO' && $pl['material_id']) {
                    $lista[] = ['material_id' => $pl['material_id'], 'material' => $pl['material'], 'largo_mm' => $b['sobrante_mm'],
                        'origen' => $b['origen'] === 'RETAZO' ? 'Retazo '.$b['retazo_codigo'] : 'Barra '.($i + 1)];
                }
            }
        }

        return $lista;
    }

    /**
     * Cierra la matriz: crea en inventario los retazos confirmados (DISPONIBLE, con la matriz de origen). Estado → CERRADA.
     *
     * @param  array<array{material_id:int, largo_mm:string}>  $retazosConfirmados
     */
    public static function cerrar(MatrizCorte $m, array $retazosConfirmados): void
    {
        self::exigir($m, ['SURTIDA'], 'cerrar');
        DB::transaction(function () use ($m, $retazosConfirmados) {
            Journal::firmar(config('sula.usuario'));
            foreach ($retazosConfirmados as $r) {
                FlujoInventario::retazoNuevo((int) $r['material_id'], (string) $r['largo_mm'], null, null, 'Sobrante de '.$m->folio, $m->id);
            }
            $m->update(['estado' => 'CERRADA', 'cerrada_en' => now(), 'cerrada_por' => config('sula.usuario')]);
        });
    }

    // ------------------------------------------------------------------
    // Utilidades
    // ------------------------------------------------------------------

    /** Todas las piezas de la foto (solo de modelos que van) con su código y total. */
    public static function piezasDeLaFoto(?array $foto): array
    {
        $lista = [];
        foreach ($foto['arbol'] ?? [] as $mo) {
            if ((int) $mo['cantidad'] <= 0) {
                continue;
            }
            foreach ($mo['subensambles'] as $s) {
                foreach ($s['piezas'] as $p) {
                    $lista[] = $p;
                }
            }
        }

        return $lista;
    }

    /** "2-1-0071-0007-08 POSTE.pdf" o "…0007/08…" → "0007/08" (clave doble). */
    public static function grupo(string $nombre): ?string
    {
        return preg_match('/\d-\d-\d{4}-(\d{4})\s*[\/_]\s*(\d{2,4})\b/u', $nombre, $m) ? $m[1].'/'.$m[2] : null;
    }

    private static function exigir(MatrizCorte $m, array $estados, string $accion): void
    {
        if (! in_array($m->estado, $estados, true)) {
            $estado = mb_strtolower(MatrizCorte::ESTADOS[$m->estado] ?? $m->estado);
            throw new ErrorMatriz("No se puede {$accion} en una matriz {$estado}.");
        }
    }

    private static function parametros(array $nuevos, array $actuales): array
    {
        $p = $actuales;
        foreach (['barra_mm' => 'La barra', 'disco_mm' => 'El disco', 'despunte_mm' => 'El despunte', 'retazo_minimo_mm' => 'El retazo mínimo'] as $k => $nombre) {
            if (isset($nuevos[$k]) && $nuevos[$k] !== '') {
                $p[$k] = self::entero($nuevos[$k], $nombre);
            }
        }
        if (($p['barra_mm'] ?? 1) <= 0) {
            throw new ErrorMatriz('La barra debe medir más de 0 mm.');
        }
        if (isset($nuevos['merma']) && $nuevos['merma'] !== '') {
            $merma = self::decimal($nuevos['merma'], 'La merma', true);
            $p['merma'] = BigDecimal::of($merma)->isGreaterThan(1) ? (string) BigDecimal::of($merma)->dividedBy(100, 4, RoundingMode::HalfUp) : $merma;
        }

        return $p;
    }

    private static function entero(mixed $v, string $que): int
    {
        $s = trim((string) $v);
        if ($s === '') {
            return 0;
        }
        if (! preg_match('/^\d+$/', $s)) {
            throw new ErrorMatriz("{$que} debe ser un número entero (0 o más).");
        }

        return (int) $s;
    }

    private static function decimal(mixed $v, string $que, bool $ceroValido = false): string
    {
        $s = str_replace(',', '', trim((string) $v));
        if (! is_numeric($s) || (float) $s < 0 || (! $ceroValido && (float) $s == 0)) {
            throw new ErrorMatriz("{$que} debe ser un número ".($ceroValido ? 'de 0 o más.' : 'mayor que 0.'));
        }

        return (string) BigDecimal::of($s)->strippedOfTrailingZeros();
    }

    private static function texto(mixed $v): ?string
    {
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    private static function fecha(mixed $v): ?string
    {
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            throw new ErrorMatriz('Fecha no válida.');
        }

        return $s;
    }
}
