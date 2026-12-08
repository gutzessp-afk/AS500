<?php

namespace App\Console\Commands;

use App\Support\Journal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Carga en Neon el JSON de as500:exportar-despieces (se usa una sola vez).
 *
 * Antes deben existir en Neon los planos (SincronizarPlanos) y los materiales (CargarSemilla).
 * - Todo en UNA transacción: si algo falla, no queda nada a medias.
 * - Se puede correr dos veces: si el plano ya tiene esa versión de despiece, la salta.
 * - --probar hace todo y al final deshace (para ver el resultado sin guardar).
 * - El journal de Neon registra cada alta firmada como "importacion-sqlite".
 */
class ImportarDespieces extends Command
{
    protected $signature = 'as500:importar-despieces {archivo : JSON en datos-privados/} {--probar : Hace todo y al final deshace}';

    protected $description = 'Importa a Neon los despieces exportados del SQLite viejo';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('La base actual no es PostgreSQL (Neon). Revisa DB_CONNECTION en el .env.');

            return self::FAILURE;
        }

        $ruta = str_starts_with($this->argument('archivo'), '/') ? $this->argument('archivo') : base_path($this->argument('archivo'));
        if (! is_file($ruta)) {
            $this->error("No existe {$ruta}");

            return self::FAILURE;
        }
        $json = json_decode(file_get_contents($ruta), true, flags: JSON_THROW_ON_ERROR);

        $materiales = DB::table('materiales')->pluck('id', 'clave');
        $conteo = ['despieces' => 0, 'subensambles' => 0, 'piezas' => 0, 'ia_llamadas' => 0];
        $saltados = [];
        $sinPlano = [];
        $sinMaterial = [];

        try {
            DB::transaction(function () use ($json, $materiales, &$conteo, &$saltados, &$sinPlano, &$sinMaterial) {
                Journal::firmar('importacion-sqlite');

                foreach ($json['despieces'] as $d) {
                    $planoId = $this->buscarPlano($d['plano']);
                    if (! $planoId) {
                        $sinPlano[] = $d['plano']['clave'].' · '.$d['plano']['nombre'].' (v'.$d['version'].')';

                        continue;
                    }
                    if (DB::table('despieces')->where('plano_id', $planoId)->where('version', $d['version'])->exists()) {
                        $saltados[] = $d['plano']['clave'].' v'.$d['version'];

                        continue;
                    }

                    $despiece = DB::table('despieces')->insertGetId([
                        'plano_id' => $planoId,
                        'version' => $d['version'],
                        'estado' => $d['estado'],
                        'origen' => $d['origen'],
                        'con_dibujos' => $d['con_dibujos'],
                        'datos' => json_encode($d['datos'] ?: new \stdClass, JSON_UNESCAPED_UNICODE),
                        'progreso' => $d['progreso'],
                        'error' => $d['error'],
                        'aprobado_en' => $d['aprobado_en'],
                        'aprobado_por' => $d['aprobado_por'],
                        'creado_en' => $d['creado_en'],
                        'actualizado_en' => $d['actualizado_en'],
                    ]);
                    $conteo['despieces']++;

                    foreach ($d['subensambles'] as $s) {
                        $sub = DB::table('despiece_subensambles')->insertGetId([
                            'despiece_id' => $despiece, 'orden' => $s['orden'], 'nombre' => $s['nombre'],
                            'cantidad' => $s['cantidad'], 'pagina' => $s['pagina'], 'notas' => $s['notas'],
                        ]);
                        $conteo['subensambles']++;

                        foreach ($s['piezas'] as $p) {
                            $materialId = null;
                            if ($p['material_clave'] !== null) {
                                $materialId = $materiales[$p['material_clave']] ?? null;
                                if (! $materialId) {
                                    $sinMaterial[$p['material_clave']] = true;   // queda NULL con su material_texto
                                }
                            }
                            DB::table('despiece_piezas')->insert([
                                'subensamble_id' => $sub, 'orden' => $p['orden'], 'descripcion' => $p['descripcion'],
                                'material_texto' => $p['material_texto'], 'material_id' => $materialId,
                                'cantidad' => $p['cantidad'], 'largo_mm' => $p['largo_mm'], 'ancho_mm' => $p['ancho_mm'],
                                'perimetro_pintable_mm' => $p['perimetro_pintable_mm'], 'caras_pintables' => $p['caras_pintables'],
                                'pagina' => $p['pagina'], 'notas' => $p['notas'],
                                'avisos' => json_encode($p['avisos'] ?? [], JSON_UNESCAPED_UNICODE),
                            ]);
                            $conteo['piezas']++;
                        }
                    }

                    foreach ($d['ia_llamadas'] as $i) {
                        DB::table('ia_llamadas')->insert(['despiece_id' => $despiece] + $i);
                        $conteo['ia_llamadas']++;
                    }
                }

                if ($this->option('probar')) {
                    throw new RuntimeException('__probar__');   // deshace todo a propósito
                }
            });
        } catch (RuntimeException $e) {
            if ($e->getMessage() !== '__probar__') {
                throw $e;
            }
        }

        $this->line($this->option('probar') ? '<comment>PRUEBA: no se guardó nada.</comment>' : '<info>Importación guardada.</info>');
        $this->table(['Qué', 'En el JSON', 'Importados'], collect($conteo)
            ->map(fn ($n, $k) => [$k, $json['conteo'][$k] ?? '—', $n])->values());

        foreach ($saltados as $s) {
            $this->line("Ya existía (saltado): {$s}");
        }
        foreach ($sinPlano as $s) {
            $this->warn("Plano no encontrado en Neon: {$s}");
        }
        foreach (array_keys($sinMaterial) as $m) {
            $this->warn("Material no encontrado (la pieza queda sin material): {$m}");
        }

        return self::SUCCESS;
    }

    /** Por origen + archivo_id; si no, por clave + nombre, y solo si hay exactamente uno. */
    private function buscarPlano(array $p): ?int
    {
        $id = DB::table('planos')->where('origen', $p['origen'])->where('archivo_id', $p['archivo_id'])->value('id');
        if ($id) {
            return (int) $id;
        }
        $ids = DB::table('planos')->where('clave', $p['clave'])->where('nombre', $p['nombre'])->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
