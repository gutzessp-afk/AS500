<?php

namespace App\Pedidos;

use App\Matriz\CalculoMatriz;
use App\Models\Matriz;
use App\Models\Pedido;
use App\Support\Fechas;
use App\Support\Tablero;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos (v0.7 §3.5): subir el PDF → revisar partidas (cada una con su matriz aprobada) → liberar a producción.
 * Al liberar se crea la orden OP-{pedido}-{consecutivo} y se congela todo en "foto" (piezas, áreas, horas):
 * aunque después cambie una matriz, la orden que ya salió no cambia.
 */
final class FlujoPedidos
{
    /** Guarda lo que se leyó del PDF (y lo que la persona corrigió) como pedido Nuevo. */
    public static function guardar(array $d): Pedido
    {
        $numero = trim((string) ($d['numero'] ?? ''));
        if ($numero === '') {
            throw new ErrorPedido('Escribe el número de pedido.');
        }
        $partidas = array_values(array_filter($d['partidas'] ?? [], fn ($p) => trim((string) ($p['clave'] ?? '')) !== '' && (int) ($p['cantidad'] ?? 0) > 0));
        if (! $partidas) {
            throw new ErrorPedido('El pedido no tiene partidas con clave y cantidad.');
        }
        $entregaTexto = trim((string) ($d['entrega'] ?? ''));
        $entrega = Fechas::leer($entregaTexto);
        if ($entregaTexto !== '' && $entrega === null) {
            throw new ErrorPedido("No entendí la fecha de entrega «{$entregaTexto}». Escríbela como 03/12/2026.");
        }

        return DB::transaction(function () use ($d, $numero, $partidas, $entrega) {
            $pedido = Pedido::create([
                'numero' => $numero,
                'estado' => 'NUEVO',   // explícito: el default de la base no regresa al modelo recién creado
                'cliente' => self::nulo($d['cliente'] ?? null),
                'cliente_final' => self::nulo($d['cliente_final'] ?? null),
                'referencia' => self::nulo($d['referencia'] ?? null),
                'elaborado_por' => self::nulo($d['elaborado_por'] ?? null),
                'observaciones' => self::nulo($d['observaciones'] ?? null),
                'fecha' => Fechas::leer($d['fecha'] ?? null)?->toDateString(),
                'entrega' => $entrega?->toDateString(),
                'archivo' => self::nulo($d['archivo'] ?? null),
                'metodo' => self::nulo($d['metodo'] ?? null),
                'avisos' => array_values($d['avisos'] ?? []),
            ]);
            foreach ($partidas as $i => $p) {
                $pedido->partidas()->create([
                    'clave' => trim($p['clave']),
                    'descripcion' => trim((string) ($p['descripcion'] ?? '')),
                    'unidad' => self::nulo($p['unidad'] ?? null),
                    'cantidad' => (int) $p['cantidad'],
                    'orden' => $i,
                ]);
            }
            self::ligar($pedido);

            return $pedido;
        });
    }

    /** Pone en cada partida la matriz APROBADA de su clave (mientras el pedido sea Nuevo). */
    public static function ligar(Pedido $pedido): void
    {
        if ($pedido->estado !== 'NUEVO') {
            return;
        }
        $claves = $pedido->partidas()->pluck('clave')->unique()->all();
        $aprobadas = Matriz::whereIn('clave', $claves)->where('estado', 'APROBADA')->pluck('id', 'clave');
        foreach ($pedido->partidas()->get() as $p) {
            $id = $aprobadas[$p->clave] ?? null;
            if ($p->matriz_id !== $id) {
                $p->update(['matriz_id' => $id]);
            }
        }
        $pedido->unsetRelation('partidas');
    }

    /** Partidas sin matriz aprobada (no se puede liberar mientras haya). */
    public static function faltantes(Pedido $pedido): array
    {
        return $pedido->partidas->filter(fn ($p) => $p->matriz_id === null)->values()->all();
    }

    public static function cambiarEntrega(Pedido $pedido, string $texto): void
    {
        if ($pedido->estado === 'TERMINADO') {
            throw new ErrorPedido('El pedido ya está terminado.');
        }
        $texto = trim($texto);
        $f = Fechas::leer($texto);
        if ($texto !== '' && $f === null) {
            throw new ErrorPedido("No entendí la fecha «{$texto}». Escríbela como 03/12/2026.");
        }
        $pedido->update(['entrega' => $f?->toDateString()]);
    }

    /** Liberar a producción: crea la orden, guarda la foto y el pedido pasa a "En producción". */
    public static function liberar(Pedido $pedido): Pedido
    {
        if ($pedido->estado !== 'NUEVO') {
            throw new ErrorPedido('Este pedido ya se liberó.');
        }
        self::ligar($pedido);
        $pedido->load('partidas.matriz');
        if ($faltan = self::faltantes($pedido)) {
            $claves = implode(', ', array_unique(array_map(fn ($p) => $p->clave, $faltan)));
            throw new ErrorPedido("Falta la matriz aprobada de: {$claves}. Súbela y apruébala en Matrices de corte.");
        }

        return DB::transaction(function () use ($pedido) {
            $pedido = Pedido::lockForUpdate()->findOrFail($pedido->id);
            $pedido->load('partidas.matriz');
            $prefijo = 'OP-'.$pedido->numero.'-';
            $n = Pedido::where('orden', 'like', $prefijo.'%')->count() + 1;
            $orden = $prefijo.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
            $foto = self::foto($pedido, $orden);
            $pedido->forceFill([
                'estado' => 'LIBERADO',
                'orden' => $orden,
                'foto' => $foto,
                'horas' => $foto['horas'],
                'liberado_en' => now(),
                'liberado_por' => config('sula.usuario'),
            ])->save();
            Tablero::olvidar();

            return $pedido;
        });
    }

    public static function terminar(Pedido $pedido): void
    {
        if ($pedido->estado !== 'LIBERADO') {
            throw new ErrorPedido('Solo se marca terminado un pedido que está en producción.');
        }
        $pedido->forceFill(['estado' => 'TERMINADO', 'terminado_en' => now(), 'terminado_por' => config('sula.usuario')])->save();
    }

    /**
     * Todo lo que lleva la orden: encabezado, cada partida con su matriz y sus cuentas, y los totales por área.
     * Un pedido liberado se lee SIEMPRE de su foto.
     */
    public static function documento(Pedido $pedido): array
    {
        if ($pedido->foto) {
            return $pedido->foto;
        }
        $pedido->loadMissing('partidas.matriz');

        return self::foto($pedido, null);
    }

    private static function foto(Pedido $pedido, ?string $orden): array
    {
        $areas = CalculoMatriz::areas();
        $modelos = [];
        foreach ($pedido->partidas as $p) {
            $m = $p->matriz;
            $datos = $m?->datos ?? ['subensambles' => []];
            $modelos[] = [
                'clave' => $p->clave,
                'modelo' => $m?->modelo ?: $p->descripcion,
                'descripcion' => $p->descripcion,
                'cantidad' => $p->cantidad,
                'matriz_id' => $m?->id,
                'version' => $m?->version,
                'datos' => $datos,
                'calculo' => CalculoMatriz::calcular($datos, $areas, $p->cantidad),
                'por_mueble' => CalculoMatriz::calcular($datos, $areas, 1),
            ];
        }

        return [
            'titulo' => 'Pedido '.$pedido->numero,
            'cliente' => $pedido->cliente,
            'referencia' => $pedido->referencia,
            'pedido' => $pedido->numero,
            'orden' => $orden ?? $pedido->orden,
            'entrega' => $pedido->entrega?->toDateString(),
            'generado' => now()->toDateTimeString(),
            'areas' => $areas,
        ] + self::totales($modelos);
    }

    /** Suma de todas las partidas: muebles, piezas, horas, turnos y por área. */
    public static function totales(array $modelos): array
    {
        $porArea = [];
        $piezas = 0;
        $minutos = 0.0;
        $muebles = 0;
        foreach ($modelos as $m) {
            $muebles += $m['cantidad'];
            $piezas += $m['calculo']['piezas'];
            $minutos += $m['calculo']['minutos'];
            foreach ($m['calculo']['por_area'] as $clave => $a) {
                $porArea[$clave] ??= ['nombre' => $a['nombre'], 'minutos_pieza' => $a['minutos_pieza'], 'suma' => $a['suma'], 'piezas' => 0, 'minutos' => 0.0, 'horas' => 0.0];
                $porArea[$clave]['piezas'] += $a['piezas'];
                $porArea[$clave]['minutos'] = round($porArea[$clave]['minutos'] + $a['minutos'], 2);
                $porArea[$clave]['horas'] = round($porArea[$clave]['minutos'] / 60, 2);
            }
        }
        $horas = round($minutos / 60, 2);

        return ['modelos' => $modelos, 'muebles' => $muebles, 'piezas' => $piezas, 'minutos' => round($minutos, 2),
            'horas' => $horas, 'turnos' => CalculoMatriz::turnos($horas), 'por_area' => $porArea];
    }

    private static function nulo(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
