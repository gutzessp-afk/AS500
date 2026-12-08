<?php

namespace App\Matriz;

use App\Models\Calibre;
use App\Models\Despiece;
use App\Models\DespieceSubensamble;
use App\Models\InventarioRetazo;
use App\Models\Material;
use App\Models\MatrizCorte;
use App\Models\Proceso;
use App\Planos\Normalizador;
use App\Planos\RutaProduccion;
use App\Support\Tablero;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Arma la matriz de corte de un proyecto (spec §A.5): despieces APROBADOS de sus modelos + cuántos muebles de cada uno.
 *
 *   arbol       → modelo → subensamble → pieza, con "por unidad" y "total" en cada nivel (el pizarrón)
 *   tiempos     → piezas, segundos y horas por proceso (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón)
 *   grupos      → las mismas piezas agrupadas por material (para el área de corte)
 *   plan        → plan de corte de tubo por material (Optimizador)
 *   resumen     → materiales clasificados: tubo, lámina, tableros, plásticos, herrajes, acabado
 *   indicadores → números de la cabecera
 *   por_confirmar → piezas con algo que falta (medidas, material, pieza más larga que la barra)
 *
 * Al emitir, todo esto se guarda en matrices_corte.contenido (la foto) y ya no cambia.
 */
final class ArmadorMatriz
{
    /** Clases de material en el orden en que van en la tabla de corte y en el resumen. */
    public const CLASES = [
        'TUBO' => 'Tubo y perfil',
        'LAMINA' => 'Lámina',
        'TABLERO' => 'Tableros y madera',
        'PLASTICO' => 'Plásticos e impresión',
        'HERRAJE' => 'Herrajes y tornillería',
        'OTRO' => 'Otros',
    ];

    /** Clases que se cortan (sin medidas no se puede emitir). */
    public const CORTABLES = ['TUBO', 'LAMINA', 'TABLERO', 'PLASTICO'];

    /** Hoja de 4×8 pies en m² (cuando el catálogo no dice otra cosa). */
    public const HOJA_4X8_M2 = '2.972';

    /**
     * El despiece que usa cada plano en una matriz BORRADOR, y en qué estado está:
     *   APROBADO       el aprobado
     *   LEYENDO        se está leyendo (si ya había uno en revisión, mientras tanto se usa ese)
     *   SIN_APROBAR    el más nuevo en revisión (BORRADOR)
     *   ERROR          la última lectura falló y no hay ninguno en revisión
     *   SIN_DESPIECE   nunca se ha leído
     *
     * @param  int[]  $planoIds
     * @return array<int, array{estado:string, contenido:?Despiece, leyendo:?Despiece, error:?string}>
     */
    public static function vigentes(array $planoIds): array
    {
        $porPlano = Despiece::whereIn('plano_id', $planoIds ?: [0])
            ->whereIn('estado', ['APROBADO', 'BORRADOR', 'LEYENDO', 'ERROR'])
            ->orderByDesc('version')->get()->groupBy('plano_id');
        $r = [];
        foreach ($planoIds as $id) {
            $lista = $porPlano[$id] ?? collect();
            $aprobado = $lista->firstWhere('estado', 'APROBADO');
            $borrador = $lista->firstWhere('estado', 'BORRADOR');
            $leyendo = $lista->firstWhere('estado', 'LEYENDO');
            $ultimo = $lista->first();
            $estado = match (true) {
                (bool) $aprobado => 'APROBADO',
                (bool) $leyendo => 'LEYENDO',
                (bool) $borrador => 'SIN_APROBAR',
                $ultimo?->estado === 'ERROR' => 'ERROR',
                default => 'SIN_DESPIECE',
            };
            $r[$id] = [
                'estado' => $estado,
                'contenido' => $aprobado ?? $borrador,
                'leyendo' => $leyendo,
                'error' => $estado === 'ERROR' ? $ultimo->error : null,
            ];
        }

        return $r;
    }

    /**
     * @param  array<int, array<array{id:int, codigo:string, largo_mm:string}>>|null  $retazos  material_id → retazos DISPONIBLES (Parte B).
     *                                                                                          null = los lee del inventario si existe.
     */
    public static function armar(MatrizCorte $m, ?array $retazos = null): array
    {
        $p = $m->parametros();
        $catalogo = self::catalogo($m);
        $idsProceso = Proceso::claves();

        $modelos = $m->modelos()->with('plano')->get();
        // Borrador: el despiece vigente de cada plano (aprobado o el más nuevo). Emitiendo: igual, y emitir exige aprobados.
        $vigentes = self::vigentes($modelos->pluck('plano_id')->unique()->values()->all());
        $idsDespiece = collect($vigentes)->map(fn ($v) => $v['contenido']?->id)->filter()->values();
        $estructura = $idsDespiece->isNotEmpty()
            ? DespieceSubensamble::whereIn('despiece_id', $idsDespiece)->with('piezas.procesos')->orderBy('orden')->orderBy('id')->get()->groupBy('despiece_id')
            : collect();
        foreach ($vigentes as $v) {
            $v['contenido']?->setRelation('subensambles', $estructura[$v['contenido']->id] ?? collect());
        }
        $idsMaterial = collect($vigentes)->flatMap(fn ($v) => $v['contenido']?->subensambles->flatMap(fn ($s) => $s->piezas->pluck('material_id')) ?? [])->filter()->unique();
        $materiales = $idsMaterial->isNotEmpty() ? Material::whereIn('id', $idsMaterial)->get()->keyBy('id') : collect();
        $kgPorM2 = Calibre::kgPorM2();

        $arbol = [];
        $filasTiempo = [];
        $porConfirmar = [];
        $grupos = [];
        $lineales = [];      // material → piezas físicas para el Optimizador
        $acumulado = [];     // material → totales para el resumen
        $muebles = 0;
        $piezasTotal = BigDecimal::zero();
        $acabados = [];
        $clientes = [];

        $estadosDespiece = [];
        foreach ($modelos as $mo) {
            $plano = $mo->plano;
            $v = $vigentes[$mo->plano_id];
            $d = $v['contenido'];
            $cantidad = (int) $mo->cantidad;
            $estadosDespiece[] = ['estado' => $v['estado'], 'cantidad' => $cantidad];
            if ($cantidad > 0) {
                $aviso = match ($v['estado']) {
                    'LEYENDO' => $d ? null : 'Leyendo el despiece…',
                    'ERROR' => 'No se pudo leer el despiece: '.mb_substr((string) $v['error'], 0, 160),
                    'SIN_DESPIECE' => 'Falta leer el despiece',
                    default => null,
                };
                if ($aviso) {
                    $porConfirmar[] = ['codigo' => substr((string) $plano->clave, -4), 'modelo' => $plano->clave, 'plano_id' => $plano->id,
                        'descripcion' => self::nombreDePlano($plano->nombre), 'aviso' => $aviso, 'bloquea' => true];
                }
            }
            $d ??= new Despiece(['datos' => []]);   // sin despiece todavía: el modelo entra vacío
            if (! $d->relationLoaded('subensambles')) {
                $d->setRelation('subensambles', collect());
            }
            $va = $cantidad > 0;
            $sufijo = substr((string) $plano->clave, -4);
            $muebles += $cantidad;
            if ($va && ($a = $d->datos['plano']['acabado'] ?? null)) {
                $acabados[$a] = true;
            }
            if ($c = $d->datos['plano']['cliente'] ?? null) {
                $clientes[$c] = true;
            }
            $leyendaInversa = array_flip(array_map('strval', $d->datos['leyenda'] ?? []));

            $modelo = [
                'modelo_id' => $mo->id,
                'plano_id' => $plano->id,
                'clave' => $plano->clave,
                'grupo' => $mo->grupo,
                'descripcion' => $d->datos['plano']['descripcion'] ?? self::nombreDePlano($plano->nombre),
                'revision' => $plano->revision,
                'despiece_id' => $d->id,
                'despiece_version' => $d->version,
                'despiece_estado' => $v['estado'],
                'progreso' => $v['leyendo']?->progreso,
                'error' => $v['error'],
                'cantidad' => $cantidad,
                'piezas_total' => '0',
                'subensambles' => [],
            ];
            $piezasModelo = BigDecimal::zero();

            $n = 0;
            foreach ($d->subensambles as $s) {
                $general = mb_strtoupper(trim($s->nombre)) === Normalizador::SIN_SUBENSAMBLE;
                $numSub = $general ? 0 : ++$n;
                $codSub = $sufijo.'-'.str_pad((string) $numSub, 2, '0', STR_PAD_LEFT);
                $porUnidadSub = BigDecimal::of((string) $s->cantidad);
                $totalSub = $porUnidadSub->multipliedBy($cantidad);
                $metales = $s->piezas->filter(fn ($pz) => ($materiales[$pz->material_id]->categoria ?? null) === 'METAL')->count();

                $sub = [
                    'codigo' => $codSub,
                    'nombre' => $s->nombre,
                    'por_unidad' => self::txt($porUnidadSub),
                    'total' => self::txt($totalSub),
                    'pagina' => $s->pagina,
                    'piezas' => [],
                ];

                foreach ($s->piezas->values() as $j => $pz) {
                    $mat = $pz->material_id ? ($materiales[$pz->material_id] ?? null) : null;
                    $matArr = $mat ? ['categoria' => $mat->categoria, 'tipo' => $mat->tipo_calculo, 'descripcion' => $mat->descripcion, 'calibre' => $mat->calibre] : null;
                    $texto = (string) ($pz->material_texto ?? '');
                    $clase = self::clase($matArr, $texto, (string) $pz->descripcion);
                    $porUnidad = BigDecimal::of((string) $pz->cantidad);
                    $total = $porUnidad->multipliedBy($totalSub);
                    $codigo = $codSub.'-'.str_pad((string) ($j + 1), 2, '0', STR_PAD_LEFT);
                    $largo = (string) $pz->largo_mm;
                    $ancho = (string) $pz->ancho_mm;

                    // Procesos de la pieza (las "X"): clave → segundos propios (null = los del catálogo)
                    $marcados = [];
                    foreach ($pz->procesos as $pp) {
                        $clave = $idsProceso[$pp->proceso_id] ?? null;
                        if ($clave && isset($catalogo[$clave])) {
                            $marcados[$clave] = $pp->segundos_por_pieza !== null ? (string) $pp->segundos_por_pieza : null;
                        }
                    }
                    $fila = TiemposProceso::fila(self::txt($total), $marcados, $catalogo);
                    $procesos = [];
                    foreach ($fila['por_proceso'] as $clave => $seg) {
                        $procesos[$clave] = ['cantidad' => self::txt($total), 'segundos' => $seg];
                    }

                    // Avisos de la matriz
                    $avisos = [];
                    $bloquea = false;
                    if (in_array($clase, self::CORTABLES, true)) {
                        if ((float) $largo <= 0) {
                            $avisos[] = 'Falta el largo';
                            $bloquea = true;
                        }
                        if ($clase !== 'TUBO' && (float) $ancho <= 0) {
                            $avisos[] = 'Falta el ancho';
                            $bloquea = true;
                        }
                    }
                    if (! $mat) {
                        $avisos[] = 'Sin material del catálogo';
                        $bloquea = $bloquea || in_array($clase, self::CORTABLES, true);
                    }
                    $sinProcesos = ! $marcados && ! in_array($clase, ['HERRAJE', 'OTRO'], true);

                    $pieza = [
                        'codigo' => $codigo,
                        'pieza_id' => $pz->id,
                        'descripcion' => $pz->descripcion,
                        'material' => $mat?->descripcion ?? $texto,
                        'material_texto' => $texto,
                        'material_id' => $mat?->id,
                        'material_clave' => $mat?->clave,
                        'leyenda' => $leyendaInversa[$texto] ?? null,
                        'clase' => $clase,
                        'por_unidad' => self::txt($porUnidad),
                        'total' => self::txt($total),
                        'largo_mm' => self::txt(BigDecimal::of($largo)),
                        'ancho_mm' => self::txt(BigDecimal::of($ancho)),
                        'espesor' => self::espesor($texto.' '.($mat?->descripcion ?? '')),
                        'notas' => $pz->notas,
                        'especificaciones' => self::especificaciones((string) $pz->notas, (string) $pz->descripcion),
                        'pagina' => $pz->pagina,
                        'procesos' => $procesos,
                        'total_segundos' => $fila['total_segundos'],
                        'ruta' => RutaProduccion::texto(RutaProduccion::ruta($pz->only(['descripcion', 'notas', 'material_texto', 'largo_mm', 'ancho_mm', 'perimetro_pintable_mm', 'caras_pintables']), $matArr, $metales)),
                        'avisos' => $avisos,
                        'sin_procesos' => $sinProcesos,
                    ];
                    $sub['piezas'][] = $pieza;

                    if (! $va) {
                        continue;
                    }
                    // Lo que solo cuenta si el modelo va en el pedido
                    $piezasModelo = $piezasModelo->plus($total);
                    $filasTiempo[] = ['piezas' => self::txt($total), 'por_proceso' => $fila['por_proceso']];
                    if ($avisos) {
                        $porConfirmar[] = ['codigo' => $codigo, 'modelo' => $plano->clave, 'plano_id' => $plano->id, 'descripcion' => $pz->descripcion,
                            'aviso' => implode(' · ', $avisos), 'bloquea' => $bloquea];
                    }
                    $llave = $mat ? 'M'.$mat->id : 'T:'.mb_strtoupper($texto ?: 'SIN MATERIAL');
                    self::acumular($acumulado, $llave, $clase, $mat, $texto, $total, $largo, $ancho, $kgPorM2);
                    if (! in_array($clase, ['HERRAJE', 'OTRO'], true)) {
                        $grupos[$llave] ??= ['llave' => $llave, 'clase' => $clase, 'material' => $mat?->descripcion ?? ($texto ?: 'Sin material'),
                            'material_id' => $mat?->id, 'leyenda' => $pieza['leyenda'], 'areas' => [], 'piezas_total' => '0', 'filas' => []];
                        $grupos[$llave]['filas'][] = [
                            'codigo' => $codigo, 'descripcion' => $pz->descripcion, 'subensamble' => $s->nombre, 'modelo' => $plano->clave,
                            'por_mueble' => self::txt($porUnidad->multipliedBy($porUnidadSub)), 'total' => self::txt($total),
                            'largo_mm' => $pieza['largo_mm'], 'ancho_mm' => $pieza['ancho_mm'], 'espesor' => $pieza['espesor'],
                            'especificaciones' => $pieza['especificaciones'], 'ruta' => $pieza['ruta'], 'procesos' => array_keys($procesos),
                        ];
                        $grupos[$llave]['piezas_total'] = self::txt(BigDecimal::of($grupos[$llave]['piezas_total'])->plus($total));
                        foreach (array_keys($procesos) as $clave) {
                            $grupos[$llave]['areas'][$clave] = $catalogo[$clave]['nombre'];
                        }
                    }
                    if ($clase === 'TUBO' && (float) $largo > 0) {
                        $lineales[$llave] ??= ['material' => $mat, 'texto' => $texto, 'piezas' => []];
                        $fisicas = (int) $total->toScale(0, RoundingMode::Ceiling)->toInt();
                        for ($k = 0; $k < $fisicas; $k++) {
                            $lineales[$llave]['piezas'][] = ['codigo' => $codigo, 'largo_mm' => $largo];
                        }
                    }
                }
                $modelo['subensambles'][] = $sub;
            }
            $modelo['piezas_total'] = self::txt($piezasModelo);
            $piezasTotal = $piezasTotal->plus($piezasModelo);
            $arbol[] = $modelo;
        }

        // Plan de corte de tubo
        $plan = [];
        $barras = 0;
        if ($lineales) {
            $retazos ??= self::retazosDisponibles();   // solo se leen si hay tubo que cortar
        }
        foreach ($lineales as $llave => $l) {
            $mat = $l['material'];
            $barraMm = $mat && $mat->unidad === 'm' && (float) $mat->contenido >= 1 ? (string) BigDecimal::of((string) $mat->contenido)->multipliedBy(1000)->toScale(0, RoundingMode::HalfUp) : (string) $p['barra_mm'];
            try {
                $r = Optimizador::acomodar($l['piezas'], ['barra_mm' => $barraMm] + $p, $mat ? ($retazos[$mat->id] ?? []) : []);
            } catch (ErrorMatriz $e) {
                $porConfirmar[] = ['codigo' => '', 'modelo' => '', 'plano_id' => null, 'descripcion' => $mat?->descripcion ?? $l['texto'], 'aviso' => $e->getMessage(), 'bloquea' => true];

                continue;
            }
            $barras += $r['barras_nuevas'];
            $plan[] = ['llave' => $llave, 'material' => $mat?->descripcion ?? $l['texto'], 'material_id' => $mat?->id, 'barra_mm' => $barraMm] + $r;
            $acumulado[$llave]['barras'] = $r['barras_nuevas'];
            $acumulado[$llave]['sobrante_m'] = self::txt(BigDecimal::of($r['sobrante_util_mm'])->dividedBy(1000, 2, RoundingMode::HalfUp));
            $acumulado[$llave]['retazos_usados'] = $r['retazos_usados'];
        }

        // Orden: clase, luego código de leyenda, luego nombre
        $ordenClase = array_flip(array_keys(self::CLASES));
        $ordenar = fn ($a, $b) => [$ordenClase[$a['clase']], $a['leyenda'] === null, (string) $a['leyenda'], $a['material']]
            <=> [$ordenClase[$b['clase']], $b['leyenda'] === null, (string) $b['leyenda'], $b['material']];
        $grupos = array_values($grupos);
        usort($grupos, $ordenar);
        foreach ($grupos as &$g) {
            $g['areas'] = array_values($g['areas']);
        }
        unset($g);

        $tiempos = TiemposProceso::totales($filasTiempo, $catalogo);
        $resumen = self::resumen($acumulado, $p);
        $lamina = collect($resumen['LAMINA'] ?? []);

        return [
            'version' => 1,
            'calculada_en' => now()->toIso8601String(),
            'ficha' => [
                'folio' => $m->folio,
                'nombre' => $m->nombre,
                'proyecto' => $m->proyecto,
                'pedido' => $m->pedido,
                'cliente' => $m->cliente ?: (array_key_first($clientes) ?? null),
                'entrega' => $m->entrega?->toDateString(),
                'programada_para' => $m->programada_para?->toDateString(),
                'acabado' => implode(' · ', array_keys($acabados)) ?: null,
                'modelos_total' => $modelos->count(),
                'modelos_con_cantidad' => $modelos->where('cantidad', '>', 0)->count(),
                'muebles' => $muebles,
            ],
            'parametros' => $p,
            'procesos' => $catalogo,
            'arbol' => $arbol,
            'tiempos' => $tiempos,
            'grupos' => $grupos,
            'plan' => $plan,
            'resumen' => $resumen,
            'indicadores' => [
                'muebles' => $muebles,
                'piezas' => self::txt($piezasTotal),
                'segundos_total' => $tiempos['total_segundos'],
                'horas_total' => $tiempos['total_horas'],
                'turnos' => $tiempos['turnos'],
                'barras' => $barras,
                'm2_lamina' => self::txt($lamina->reduce(fn ($s, $f) => $s->plus(BigDecimal::of($f['m2_merma'])), BigDecimal::zero())),
                'kg_lamina' => self::txt($lamina->reduce(fn ($s, $f) => $s->plus(BigDecimal::of($f['kg'] ?? '0')), BigDecimal::zero())),
                'hojas' => (int) $lamina->sum('hojas'),
                'por_confirmar' => count($porConfirmar),
                'bloqueos' => count(array_filter($porConfirmar, fn ($x) => $x['bloquea'])),
                // Estado de los despieces (solo modelos con cantidad): emitir exige todos aprobados
                'sin_aprobar' => count(array_filter($estadosDespiece, fn ($e) => $e['cantidad'] > 0 && $e['estado'] !== 'APROBADO')),
                'leyendo' => count(array_filter($estadosDespiece, fn ($e) => $e['estado'] === 'LEYENDO')),
                'despieces' => array_count_values(array_column($estadosDespiece, 'estado')),
                'sin_procesos' => collect($arbol)->where('cantidad', '>', 0)->flatMap(fn ($mo) => collect($mo['subensambles'])->flatMap(fn ($s) => $s['piezas']))->where('sin_procesos', true)->count(),
            ],
            'por_confirmar' => $porConfirmar,
        ];
    }

    /** Procesos activos con los tiempos de ESTA matriz (los del catálogo, salvo los que se cambiaron en la matriz). */
    public static function catalogo(MatrizCorte $m): array
    {
        if ($m->congelada()) {
            return $m->contenido['procesos'];
        }
        $propios = $m->parametros['tiempos'] ?? [];
        $catalogo = Proceso::catalogo();
        foreach ($catalogo as $clave => $p) {
            if (array_key_exists($clave, $propios)) {
                $catalogo[$clave]['segundos'] = $propios[$clave] !== null && $propios[$clave] !== '' ? (string) $propios[$clave] : null;
                $catalogo[$clave]['propio'] = true;
            }
        }

        return $catalogo;
    }

    /** Retazos DISPONIBLES del inventario (Parte B), por material. Vacío si el módulo no existe. */
    public static function retazosDisponibles(): array
    {
        if (! Tablero::hay('inventario_retazos')) {
            return [];
        }

        return InventarioRetazo::where('estado', 'DISPONIBLE')->whereNull('ancho_mm')->get()
            ->groupBy('material_id')
            ->map(fn ($rs) => $rs->map(fn ($r) => ['id' => $r->id, 'codigo' => $r->codigo, 'largo_mm' => (string) $r->largo_mm])->values()->all())
            ->all();
    }

    /** Clase de material: por el catálogo y, si no hay, por el texto del plano. */
    public static function clase(?array $material, string $texto, string $descripcion = ''): string
    {
        $t = mb_strtoupper($texto.' '.($material['descripcion'] ?? ''));
        $herraje = '/PIJA|TORNILL|TUERCA|TAQUETE|RONDANA|REMACHE|RODAJA|NIVELADOR|HERRAJ|BISAGRA|CORREDERA|ANCLA/u';
        if (! $material && preg_match($herraje, mb_strtoupper($descripcion.' '.$texto))) {
            return 'HERRAJE';
        }
        if (preg_match('/PVC|ACR[IÍ]LIC|ESTIRENO|VINIL|IMPRES|POLICARB|COROPLAST|TROVICEL|S[IÍ]NTRA/u', $t)) {
            return 'PLASTICO';
        }
        if ($material) {
            return match (true) {
                $material['categoria'] === 'METAL' && $material['tipo'] === 'LINEAL' => 'TUBO',
                $material['categoria'] === 'METAL' && in_array($material['tipo'], ['AREA', 'AREA_KG'], true) => 'LAMINA',
                $material['categoria'] === 'MADERA' => 'TABLERO',
                $material['categoria'] === 'HERRAJES' || $material['tipo'] === 'PIEZA' => 'HERRAJE',
                default => 'OTRO',
            };
        }

        return match (true) {
            (bool) preg_match('/^T-|\bTUBO|\bPERFIL|\bPTR\b|ALAMBR|SOLERA|[AÁ]NGULO|REDONDO/u', $t) => 'TUBO',
            (bool) preg_match('/L[AÁ]MINA|\bLAM\b|\bCAL\.?\s*\d|\bC[.-]\s*\d{2}\b/u', $t) => 'LAMINA',
            (bool) preg_match('/MDF|MELAMIN|TRIPLAY|AGLOMERAD|MADERA|TABLERO/u', $t) => 'TABLERO',
            (bool) preg_match('/PIJA|TORNILL|TUERCA|TAQUETE|RONDANA|REMACHE|RODAJA|NIVELADOR|HERRAJ|BISAGRA|CORREDERA|ANCLA/u', $t) => 'HERRAJE',
            default => 'OTRO',
        };
    }

    /** Notas de la pieza en una línea corta: unión a 45°, barrenos, doblez, TIG… */
    public static function especificaciones(string $notas, string $descripcion = ''): string
    {
        $t = mb_strtoupper($notas.' '.$descripcion);
        $partes = [];
        if (preg_match('/45\s*°|45\s*GRADOS|INGLETE/u', $t)) {
            $partes[] = 'Unión a 45°';
        }
        if (preg_match_all('/(\d+)\s*X\s*[ØΦ]\s*([\d\/.]+\S*)/u', $t, $m, PREG_SET_ORDER)) {
            foreach ($m as $b) {
                $partes[] = "{$b[1]} barrenos Ø{$b[2]}";
            }
        } elseif (preg_match('/BARRENO|THRU/u', $t)) {
            $partes[] = 'Barrenos';
        }
        if (preg_match('/DOBL|90\s*°/u', $t)) {
            $partes[] = 'Doblez';
        }
        if (preg_match('/TIG/u', $t)) {
            $partes[] = 'Soldar TIG y pulir';
        } elseif (preg_match('/SOLD|PUNTEA/u', $t)) {
            $partes[] = 'Soldar';
        }
        if (preg_match('/DESAG/u', $t)) {
            $partes[] = 'Desagüe';
        }

        return implode(' · ', array_unique($partes)) ?: trim(mb_substr(preg_replace('/\s+/', ' ', $notas), 0, 80));
    }

    // ------------------------------------------------------------------

    private static function acumular(array &$acc, string $llave, string $clase, ?Material $mat, string $texto, BigDecimal $total, string $largo, string $ancho, array $kgPorM2): void
    {
        $acc[$llave] ??= [
            'clase' => $clase,
            'material' => $mat?->descripcion ?? ($texto ?: 'Sin material'),
            'material_id' => $mat?->id,
            'clave' => $mat?->clave,
            'unidad' => $mat?->unidad,
            'contenido' => $mat ? (string) $mat->contenido : null,
            'presentacion' => $mat?->presentacion,
            'calibre' => $mat?->calibre ?? TiemposProceso::calibre($texto),
            'piezas' => '0',
            'mm' => '0',
            'mm2' => '0',
        ];
        $a = &$acc[$llave];
        $a['piezas'] = (string) BigDecimal::of($a['piezas'])->plus($total);
        $a['mm'] = (string) BigDecimal::of($a['mm'])->plus($total->multipliedBy(BigDecimal::of($largo)));
        $a['mm2'] = (string) BigDecimal::of($a['mm2'])->plus($total->multipliedBy(BigDecimal::of($largo))->multipliedBy(BigDecimal::of($ancho)));
        $a['kg_m2'] = $a['calibre'] && isset($kgPorM2[$a['calibre']]) ? (string) $kgPorM2[$a['calibre']] : null;
    }

    /** Resumen de materiales por clase (spec §A.5 punto 7). */
    private static function resumen(array $acumulado, array $p): array
    {
        $merma = BigDecimal::of((string) $p['merma']);
        $res = array_fill_keys(array_keys(self::CLASES), []);
        foreach ($acumulado as $llave => $a) {
            $fila = ['llave' => $llave, 'material' => $a['material'], 'material_id' => $a['material_id'], 'clave' => $a['clave'], 'piezas' => self::txt(BigDecimal::of($a['piezas']))];
            $m2 = BigDecimal::of($a['mm2'])->dividedBy(1_000_000, 4, RoundingMode::HalfUp);
            switch ($a['clase']) {
                case 'TUBO':
                    $fila += [
                        'neto_m' => self::txt(BigDecimal::of($a['mm'])->dividedBy(1000, 2, RoundingMode::HalfUp)),
                        'barras' => $a['barras'] ?? 0,
                        'sobrante_m' => $a['sobrante_m'] ?? '0',
                        'retazos_usados' => $a['retazos_usados'] ?? [],
                    ];
                    break;
                case 'LAMINA':
                    $conMerma = $m2->multipliedBy(BigDecimal::one()->plus($merma))->toScale(4, RoundingMode::HalfUp);
                    $hoja = $a['unidad'] === 'm2' && (float) $a['contenido'] > 0 ? BigDecimal::of($a['contenido']) : BigDecimal::of(self::HOJA_4X8_M2);
                    $fila += [
                        'm2_neto' => self::txt($m2->toScale(2, RoundingMode::HalfUp)),
                        'm2_merma' => self::txt($conMerma->toScale(2, RoundingMode::HalfUp)),
                        'kg' => $a['kg_m2'] ? self::txt($conMerma->multipliedBy(BigDecimal::of($a['kg_m2']))->toScale(2, RoundingMode::HalfUp)) : null,
                        'hojas' => $m2->isZero() ? 0 : $conMerma->dividedBy($hoja, 0, RoundingMode::Ceiling)->toInt(),
                        'hoja_m2' => (string) $hoja,
                        'calibre' => $a['calibre'],
                    ];
                    break;
                case 'TABLERO':
                case 'PLASTICO':
                    $fila += [
                        'm2_neto' => self::txt($m2->toScale(2, RoundingMode::HalfUp)),
                        'm2_merma' => self::txt($m2->multipliedBy(BigDecimal::one()->plus($merma))->toScale(2, RoundingMode::HalfUp)),
                    ];
                    break;
            }
            $res[$a['clase']][] = $fila;
        }
        foreach ($res as &$filas) {
            usort($filas, fn ($x, $y) => strcmp($x['material'], $y['material']));
        }

        return $res + ['ACABADO' => 'Se calcula en Costos'];
    }

    /** "ESP. 1.5" o "CAL. 18" o "18MM" → texto corto del espesor (si se puede saber). */
    private static function espesor(string $t): ?string
    {
        $t = mb_strtoupper($t);
        if (preg_match('/\b(\d{1,2}(?:\.\d)?)\s*MM\b/u', $t, $m)) {
            return $m[1].' mm';
        }
        if (($c = TiemposProceso::calibre($t)) !== null) {
            return 'Cal. '.$c;
        }

        return null;
    }

    private static function nombreDePlano(string $nombre): string
    {
        $s = preg_replace('/\.pdf$/i', '', $nombre);
        $s = preg_replace('/^\s*\d-\d-\d{4}-\d{4}\S*\s*[_\-]?\s*/u', '', $s);
        $s = trim(preg_replace('/\s*REV\.?\s*\d+.*$/iu', '', str_replace(['[', ']'], '', $s)));

        return $s !== '' ? mb_strtoupper($s) : $nombre;
    }

    /** BigDecimal → texto sin ceros de sobra ("40.0000" → "40"). */
    public static function txt(BigDecimal $n): string
    {
        return (string) $n->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
