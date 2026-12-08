<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pasa los despieces del SQLite viejo a un JSON en datos-privados/ (se usa una sola vez).
 *
 * Solo LEE el SQLite: abre una conexión temporal "exportar_sqlite" sin tocar el .env.
 * Los ids no sirven en Neon (allá son otros), por eso:
 *   - el plano va por origen + archivo_id (y clave + nombre de respaldo)
 *   - el material de cada pieza va por su clave
 * Las fechas de SQLite son hora local de México sin zona: se escriben con su zona (-06:00).
 */
class ExportarDespieces extends Command
{
    protected $signature = 'as500:exportar-despieces {--desde=database/database.sqlite : Archivo SQLite de donde se leen}';

    protected $description = 'Exporta los despieces del SQLite viejo a un JSON en datos-privados/';

    public function handle(): int
    {
        $archivo = base_path($this->option('desde'));
        if (! is_file($archivo)) {
            $this->error("No existe {$archivo}");

            return self::FAILURE;
        }

        config(['database.connections.exportar_sqlite' => [
            'driver' => 'sqlite', 'database' => $archivo, 'prefix' => '', 'foreign_key_constraints' => false,
        ]]);
        $db = DB::connection('exportar_sqlite');

        $planos = $db->table('planos')->get(['id', 'origen', 'archivo_id', 'clave', 'nombre'])->keyBy('id');
        $materiales = $db->table('materiales')->pluck('clave', 'id');

        $despieces = [];
        $omitidos = [];
        $conteo = ['despieces' => 0, 'subensambles' => 0, 'piezas' => 0, 'ia_llamadas' => 0];

        foreach ($db->table('despieces')->orderBy('id')->get() as $d) {
            $plano = $planos[$d->plano_id];

            // Uno a medio leer se quedaría "LEYENDO" para siempre en Neon: se vuelve a leer allá
            if ($d->estado === 'LEYENDO') {
                $omitidos[] = ['plano' => $plano->clave, 'version' => $d->version, 'motivo' => 'Estaba LEYENDO'];

                continue;
            }

            $subensambles = [];
            foreach ($db->table('despiece_subensambles')->where('despiece_id', $d->id)->orderBy('orden')->orderBy('id')->get() as $s) {
                $piezas = $db->table('despiece_piezas')->where('subensamble_id', $s->id)->orderBy('orden')->orderBy('id')->get()
                    ->map(fn ($p) => [
                        'orden' => (int) $p->orden,
                        'descripcion' => $p->descripcion,
                        'material_texto' => $p->material_texto,
                        'material_clave' => $p->material_id ? $materiales[$p->material_id] ?? null : null,
                        'cantidad' => (string) $p->cantidad,
                        'largo_mm' => (string) $p->largo_mm,
                        'ancho_mm' => (string) $p->ancho_mm,
                        'perimetro_pintable_mm' => (string) $p->perimetro_pintable_mm,
                        'caras_pintables' => (string) $p->caras_pintables,
                        'pagina' => $p->pagina,
                        'notas' => $p->notas,
                        'avisos' => json_decode($p->avisos ?: '[]', true),
                    ])->all();
                $conteo['piezas'] += count($piezas);

                $subensambles[] = [
                    'orden' => (int) $s->orden, 'nombre' => $s->nombre, 'cantidad' => (string) $s->cantidad,
                    'pagina' => $s->pagina, 'notas' => $s->notas, 'piezas' => $piezas,
                ];
            }
            $conteo['subensambles'] += count($subensambles);

            $llamadas = $db->table('ia_llamadas')->where('despiece_id', $d->id)->orderBy('id')->get()
                ->map(fn ($i) => [
                    'paso' => $i->paso, 'modelo' => $i->modelo, 'paginas' => $i->paginas,
                    'tokens_entrada' => (int) $i->tokens_entrada, 'tokens_salida' => (int) $i->tokens_salida,
                    'milisegundos' => (int) $i->milisegundos, 'ok' => (bool) $i->ok, 'error' => $i->error,
                    'creado_en' => $this->fecha($i->creado_en),
                ])->all();
            $conteo['ia_llamadas'] += count($llamadas);

            $despieces[] = [
                'plano' => ['origen' => $plano->origen, 'archivo_id' => $plano->archivo_id, 'clave' => $plano->clave, 'nombre' => $plano->nombre],
                'version' => (int) $d->version,
                'estado' => $d->estado,
                'origen' => $d->origen,
                'con_dibujos' => (bool) $d->con_dibujos,
                'datos' => json_decode($d->datos ?: '{}', true),
                'progreso' => $d->progreso,
                'error' => $d->error,
                'aprobado_en' => $this->fecha($d->aprobado_en),
                'aprobado_por' => $d->aprobado_por,
                'creado_en' => $this->fecha($d->creado_en),
                'actualizado_en' => $this->fecha($d->actualizado_en),
                'subensambles' => $subensambles,
                'ia_llamadas' => $llamadas,
            ];
            $conteo['despieces']++;
        }

        $destino = base_path('datos-privados/despieces-'.now()->format('Ymd-Hi').'.json');
        file_put_contents($destino, json_encode([
            'formato' => 1,
            'exportado_en' => now()->toIso8601String(),
            'conteo' => $conteo,
            'omitidos' => $omitidos,
            'despieces' => $despieces,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->table(['Qué', 'Cuántos'], collect($conteo)->map(fn ($n, $k) => [$k, $n])->values());
        foreach ($omitidos as $o) {
            $this->warn("Omitido: {$o['plano']} v{$o['version']} ({$o['motivo']})");
        }
        $this->info('Listo: '.str_replace(base_path().'/', '', $destino));

        return self::SUCCESS;
    }

    /** "2026-11-02 11:30:56" (hora local sin zona) → "2026-11-02T11:30:56-06:00". */
    private function fecha(?string $valor): ?string
    {
        return $valor ? CarbonImmutable::parse($valor, config('app.timezone'))->toIso8601String() : null;
    }
}
