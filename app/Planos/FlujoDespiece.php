<?php

namespace App\Planos;

use App\Cotizaciones\Flujo;
use App\Jobs\LeerPlano;
use App\Models\Cotizacion;
use App\Models\Despiece;
use App\Models\DespiecePiezaProceso;
use App\Models\MaterialAlias;
use App\Models\Plano;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reglas del despiece de un plano:
 *   leerConIa → (LEYENDO) → BORRADOR → guardar… → aprobar → APROBADO → cotizar
 *   nuevoManual / copiar → BORRADOR
 */
class FlujoDespiece
{
    /**
     * Crea una versión nueva en LEYENDO y manda el trabajo a la cola.
     * Con $despachar = false solo la crea: el despiece automático la lee en su propio trabajo.
     */
    public static function leerConIa(Plano $plano, bool $conDibujos, bool $despachar = true): Despiece
    {
        if ($plano->despieces()->where('estado', 'LEYENDO')->exists()) {
            throw new ErrorDespiece('Este plano ya se está leyendo. Espera a que termine.');
        }
        if (! config('sula.groq.api_key')) {
            throw new ErrorDespiece('Falta GROQ_API_KEY en el .env.');
        }

        $d = self::nuevaVersion($plano, ['estado' => 'LEYENDO', 'origen' => 'IA', 'con_dibujos' => $conDibujos,
            'progreso' => $despachar ? 'En la fila…' : 'Despiece automático: empezando…']);
        if ($despachar) {
            LeerPlano::dispatch($d->id);
        }

        return $d;
    }

    /**
     * Versión nueva en LEYENDO para que la lea el proceso de fondo (LeerPlanoParaMatriz):
     * primero sin IA y con Groq solo si hace falta. Si el plano ya se está leyendo, devuelve esa.
     */
    public static function enFila(Plano $plano, string $progreso = 'En la fila…'): Despiece
    {
        return $plano->despieces()->where('estado', 'LEYENDO')->orderByDesc('version')->first()
            ?? self::nuevaVersion($plano, ['estado' => 'LEYENDO', 'origen' => 'LECTOR', 'progreso' => $progreso]);
    }

    /** Despiece vacío para capturar a mano. */
    public static function nuevoManual(Plano $plano): Despiece
    {
        return DB::transaction(function () use ($plano) {
            $d = self::nuevaVersion($plano, ['estado' => 'BORRADOR', 'origen' => 'MANUAL']);
            $d->subensambles()->create(['orden' => 1, 'nombre' => Normalizador::SIN_SUBENSAMBLE, 'cantidad' => 1]);

            return $d;
        });
    }

    /**
     * Despiece SIN IA, en este orden:
     *   1. Si otra revisión del mismo plano (misma clave) ya tiene despiece aprobado → se copia.
     *   2. Si no, se lee lo que el plano trae escrito (tablas de partes y cuadro de datos).
     * Devuelve null si el plano no trae nada legible (entonces toca la IA o capturarlo a mano).
     */
    public static function sinIa(Plano $plano): ?Despiece
    {
        return self::copiarDeOtraRevision($plano) ?? self::leerSinIa($plano);
    }

    /** Copia el despiece aprobado de otra revisión del mismo plano (REV-00 → REV-01). */
    public static function copiarDeOtraRevision(Plano $plano): ?Despiece
    {
        $origen = Despiece::where('estado', 'APROBADO')
            ->whereHas('plano', fn ($q) => $q->where('clave', $plano->clave)->where('id', '!=', $plano->id))
            ->with('plano')->orderByDesc('aprobado_en')->first();

        return $origen ? self::copiar($origen, $plano, [
            'copiado_de' => "{$origen->plano->clave} {$origen->plano->revision} · v{$origen->version} aprobado",
        ]) : null;
    }

    /**
     * Lee las tablas de partes y el cuadro de datos del PDF, sin IA. Queda EN REVISIÓN como cualquier lectura.
     * Con $en (un despiece en LEYENDO ya creado, p. ej. desde la Matriz corte) lo llena en lugar de crear otra versión.
     */
    public static function leerSinIa(Plano $plano, ?Despiece $en = null): ?Despiece
    {
        $pdf = new ExtractorPdf(AlmacenPdf::ruta($plano));
        $paginas = [];
        for ($i = 1, $n = $pdf->paginas(); $i <= $n; $i++) {
            $paginas[$i] = $pdf->palabras($i);
        }
        $crudo = LectorSinIa::leer($paginas);
        if (! preg_match('/\d-\d-\d{4}-\d{4}/', (string) ($crudo['plano']['modelo'] ?? ''))) {
            $crudo['plano']['modelo'] = $plano->clave;
        }
        $doc = Normalizador::normalizar($crudo);
        if (! $doc['subensambles']) {
            return null;
        }
        [$diccionario, $materiales] = LectorPlano::catalogo();
        $doc = Normalizador::resolver($doc, $diccionario, $materiales);

        return DB::transaction(function () use ($plano, $doc, $en) {
            $datos = ['estado' => 'BORRADOR', 'origen' => 'LECTOR', 'datos' => ['plano' => $doc['plano'], 'leyenda' => $doc['leyenda']]];
            if ($en) {
                $en->update($datos + ['progreso' => null, 'error' => null]);
                $d = $en;
            } else {
                $d = self::nuevaVersion($plano, $datos);
            }
            LectorPlano::guardarEstructura($d, $doc['subensambles']);

            return $d;
        });
    }

    /** Deja constancia de que el plano no se pudo leer sin IA (el despiece automático ya no lo vuelve a intentar solo). */
    public static function marcarSinLectura(Plano $plano, string $motivo): Despiece
    {
        return self::nuevaVersion($plano, ['estado' => 'ERROR', 'origen' => 'LECTOR', 'error' => mb_substr($motivo, 0, 1000)]);
    }

    /** Copia un despiece (por ejemplo el aprobado) a una versión nueva en BORRADOR, del mismo plano o de otro. */
    public static function copiar(Despiece $origen, ?Plano $destino = null, array $datosExtra = []): Despiece
    {
        return DB::transaction(function () use ($origen, $destino, $datosExtra) {
            $d = self::nuevaVersion($destino ?? $origen->plano, ['estado' => 'BORRADOR', 'origen' => 'COPIA', 'datos' => $datosExtra + ($origen->datos ?? [])]);
            $conProcesos = Schema::hasTable('despiece_pieza_procesos');
            $procesos = [];
            foreach ($origen->subensambles()->with($conProcesos ? 'piezas.procesos' : 'piezas')->get() as $s) {
                $nuevo = $d->subensambles()->create($s->only(['orden', 'nombre', 'cantidad', 'pagina', 'notas']));
                foreach ($s->piezas as $p) {
                    $copia = $nuevo->piezas()->create($p->only(['orden', 'descripcion', 'material_texto', 'material_id', 'cantidad',
                        'largo_mm', 'ancho_mm', 'perimetro_pintable_mm', 'caras_pintables', 'pagina', 'notas', 'avisos']));
                    // Las "X" de procesos (Matriz corte) pasan a la copia
                    foreach ($conProcesos ? $p->procesos : [] as $pp) {
                        $procesos[] = ['pieza_id' => $copia->id, 'proceso_id' => $pp->proceso_id, 'segundos_por_pieza' => $pp->segundos_por_pieza];
                    }
                }
            }
            if ($procesos) {
                DespiecePiezaProceso::query()->insert($procesos);
            }

            return $d;
        });
    }

    /**
     * Guarda lo que el usuario editó. Vuelve a revisar cada pieza (avisos) con el catálogo.
     *
     * @param  array  $subensambles  como los arma la pantalla: [['nombre','cantidad','piezas'=>[…, 'pintura']]]
     */
    public static function guardar(Despiece $d, array $subensambles): void
    {
        if (! $d->esEditable()) {
            throw new ErrorDespiece('Solo se edita un despiece en BORRADOR. Usa "Nueva versión" para cambiar uno aprobado.');
        }

        $limpio = [];
        foreach ($subensambles as $s) {
            $piezas = [];
            foreach ($s['piezas'] ?? [] as $p) {
                if (trim((string) ($p['descripcion'] ?? '')) === '') {
                    continue; // renglón vacío
                }
                $piezas[] = [
                    'descripcion' => trim($p['descripcion']),
                    'material_texto' => Normalizador::llaveMaterial($p['material_texto'] ?? ''),
                    'material_id' => ($p['material_id'] ?? '') !== '' ? (int) $p['material_id'] : null,
                    'cantidad' => Normalizador::numero((string) ($p['cantidad'] ?? '')),
                    'largo_mm' => Normalizador::numero((string) ($p['largo_mm'] ?? '')),
                    'ancho_mm' => Normalizador::numero((string) ($p['ancho_mm'] ?? '')),
                    'pintura' => Normalizador::numero((string) ($p['pintura'] ?? '')) ?? '0',
                    'pagina' => is_numeric($p['pagina'] ?? null) ? (int) $p['pagina'] : null,
                    'notas' => trim((string) ($p['notas'] ?? '')),
                ];
            }
            $limpio[] = [
                'nombre' => mb_strtoupper(trim((string) ($s['nombre'] ?? ''))) ?: Normalizador::SIN_SUBENSAMBLE,
                'cantidad' => Normalizador::numero((string) ($s['cantidad'] ?? '')),
                'pagina' => is_numeric($s['pagina'] ?? null) ? (int) $s['pagina'] : null,
                'notas' => trim((string) ($s['notas'] ?? '')),
                'piezas' => $piezas,
            ];
        }

        [$diccionario, $materiales] = LectorPlano::catalogo();
        $doc = Normalizador::resolver(['leyenda' => $d->datos['leyenda'] ?? [], 'subensambles' => $limpio], $diccionario, $materiales);

        DB::transaction(function () use ($d, $doc) {
            LectorPlano::guardarEstructura($d, $doc['subensambles']);
            $d->touch();
        });
    }

    /** Cuántas piezas siguen con una cantidad que la IA no leyó (se puso 1 de relleno). */
    public static function cantidadesPorConfirmar(array $subensambles): int
    {
        return collect($subensambles)->flatMap(fn ($s) => $s['piezas'] ?? [])
            ->filter(fn ($p) => collect($p['avisos'] ?? [])->contains(
                fn ($a) => str_starts_with($a['texto'], Normalizador::AVISO_CANTIDAD)
            ))->count();
    }

    /**
     * Aprueba el despiece. Requisitos: sin avisos de error.
     * Además "aprende": cada material del plano que se resolvió a mano queda como alias.
     */
    public static function aprobar(Despiece $d): void
    {
        if (! $d->esEditable()) {
            throw new ErrorDespiece('Solo se aprueba un despiece en BORRADOR.');
        }
        $piezas = $d->piezas()->get();
        if ($piezas->isEmpty()) {
            throw new ErrorDespiece('El despiece no tiene piezas.');
        }
        $conError = $piezas->filter(fn ($p) => collect($p->avisos)->contains('nivel', 'error'))->count();
        if ($conError) {
            throw new ErrorDespiece("Hay {$conError} pieza(s) con avisos en rojo. Corrígelas y guarda antes de aprobar.");
        }

        DB::transaction(function () use ($d, $piezas) {
            foreach ($piezas as $p) {
                $alias = Normalizador::llaveMaterial($p->material_texto ?? '');
                if ($alias !== '' && ! Normalizador::esCodigoLeyenda($alias) && $p->material_id && ! MaterialAlias::find($alias)) {
                    MaterialAlias::create(['alias' => $alias, 'material_id' => $p->material_id]);
                }
            }
            Despiece::where('plano_id', $d->plano_id)->where('estado', 'APROBADO')->update(['estado' => 'REEMPLAZADO']);
            $d->update(['estado' => 'APROBADO', 'aprobado_en' => now(), 'aprobado_por' => config('sula.usuario')]);
        });
    }

    /** Crea una cotización (BORRADOR) con el despiece aprobado ya "explotado" por mueble. */
    public static function cotizar(Despiece $d, ?int $clienteId, int $cantidad): Cotizacion
    {
        if ($d->estado !== 'APROBADO') {
            throw new ErrorDespiece('Solo se cotiza un despiece APROBADO.');
        }
        if ($cantidad < 1) {
            throw new ErrorDespiece('La cantidad de muebles debe ser al menos 1.');
        }

        $subensambles = $d->subensambles()->with('piezas')->get()->map(fn ($s) => [
            'nombre' => $s->nombre,
            'cantidad' => (string) $s->cantidad,
            'piezas' => $s->piezas->map(fn ($p) => $p->only(['descripcion', 'material_id', 'cantidad', 'largo_mm',
                'ancho_mm', 'perimetro_pintable_mm', 'caras_pintables', 'notas']))->all(),
        ])->all();

        return DB::transaction(function () use ($d, $clienteId, $cantidad, $subensambles) {
            $plano = $d->plano;
            $c = Cotizacion::create([
                'estado' => 'BORRADOR', // explícito: el default de la BD no llega al objeto y guardarPiezas lo revisa
                'plano_codigo' => $plano->clave,
                'descripcion' => $d->datos['plano']['descripcion'] ?? $plano->nombre,
                'plano_rev' => $plano->revision,
                'cliente_id' => $clienteId,
                'cantidad' => $cantidad,
                'notas' => "Desde el despiece v{$d->version} del plano {$plano->nombre}",
            ]);
            Flujo::guardarPiezas($c, Normalizador::explotar($subensambles));

            return $c;
        });
    }

    private static function nuevaVersion(Plano $plano, array $datos): Despiece
    {
        $version = (int) Despiece::where('plano_id', $plano->id)->max('version') + 1;

        return $plano->despieces()->create($datos + ['version' => $version]);
    }
}
