<?php

namespace App\Inventario;

use App\Models\InventarioExistencia;
use App\Models\InventarioMaterial;
use App\Models\InventarioMovimiento;
use App\Models\InventarioRetazo;
use App\Models\Material;
use App\Support\Formato;
use App\Support\Journal;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventario de lámina y tubo (spec §B.3).
 *   - Nada se edita ni se borra: cada entrada, salida o ajuste es un movimiento nuevo.
 *   - La existencia es la suma de movimientos (vista inventario_existencias).
 *   - Una salida nunca deja la existencia en negativo. Solo un ajuste por conteo físico deja el número real.
 *   - Candado por material (pg_advisory_xact_lock) para que dos salidas a la vez no dejen negativo.
 * Cantidades en la unidad del material (m, m2 o kg). Presentaciones: barras (tubo) u hojas (lámina) = cantidad / contenido.
 */
class FlujoInventario
{
    /** Llave del candado de inventario (para no chocar con otros candados de la base). */
    private const CANDADO = 7001;

    public const MOTIVOS_ENTRADA = ['COMPRA' => 'Compra', 'DEVOLUCION' => 'Devolución', 'OTRO' => 'Otro'];

    public const MOTIVOS_SALIDA = ['MERMA' => 'Merma', 'SURTIDO_MATRIZ' => 'Surtido de matriz', 'OTRO' => 'Otro'];

    /** ¿Este material lo controla Inventarios? Solo lámina y tubo. */
    public static function controla(Material $m): bool
    {
        return $m->categoria === 'METAL' && in_array($m->tipo_calculo, ['LINEAL', 'AREA', 'AREA_KG'], true);
    }

    public static function esLamina(Material|InventarioExistencia $m): bool
    {
        return in_array($m->tipo_calculo, ['AREA', 'AREA_KG'], true);
    }

    /** Existencia actual (texto) de un material. */
    public static function existencia(int $materialId): string
    {
        return (string) BigDecimal::of((string) (InventarioMovimiento::where('material_id', $materialId)->sum('cantidad') ?: '0'))->toScale(4, RoundingMode::HalfUp);
    }

    // ------------------------------------------------------------------
    // Movimientos
    // ------------------------------------------------------------------

    public static function entrada(int $materialId, string $cantidad, string $motivo, ?string $referencia = null, ?string $nota = null): InventarioMovimiento
    {
        $c = self::positivo($cantidad, 'La cantidad');
        if (! isset(self::MOTIVOS_ENTRADA[$motivo])) {
            throw new ErrorInventario('Motivo de entrada no válido.');
        }

        return self::movimiento($materialId, function (Material $mat) use ($c, $motivo, $referencia, $nota) {
            return self::guardar($mat, 'ENTRADA', $motivo, $c, $referencia, $nota);
        });
    }

    /** Salida (se guarda en negativo). Si dejaría la existencia abajo de 0 → error "Solo hay N {unidad} de {material}". */
    public static function salida(int $materialId, string $cantidad, string $motivo, ?int $matrizId = null, ?string $referencia = null, ?string $nota = null): InventarioMovimiento
    {
        $c = self::positivo($cantidad, 'La cantidad');
        if (! isset(self::MOTIVOS_SALIDA[$motivo])) {
            throw new ErrorInventario('Motivo de salida no válido.');
        }
        if ($motivo === 'SURTIDO_MATRIZ' && ! $matrizId) {
            throw new ErrorInventario('El surtido de matriz necesita la matriz.');
        }

        return self::movimiento($materialId, function (Material $mat) use ($c, $motivo, $matrizId, $referencia, $nota) {
            $hay = BigDecimal::of(self::existencia($mat->id));
            if ($hay->minus($c)->isLessThan(0)) {
                throw new ErrorInventario('Solo hay '.Formato::num((string) $hay).' '.Formato::unidad($mat->unidad)." de {$mat->descripcion}.");
            }

            return self::guardar($mat, 'SALIDA', $motivo, $c->negated(), $referencia, $nota, $matrizId);
        });
    }

    /** Ajuste por conteo físico: guarda la diferencia (conteo − existencia). Si es 0 no guarda nada. Nota obligatoria. */
    public static function ajuste(int $materialId, string $conteoFisico, string $nota): ?InventarioMovimiento
    {
        $conteo = self::numero($conteoFisico, 'El conteo físico', true);
        if (trim($nota) === '') {
            throw new ErrorInventario('El ajuste necesita una nota (quién contó y por qué no cuadraba).');
        }

        return self::movimiento($materialId, function (Material $mat) use ($conteo, $nota) {
            $diferencia = $conteo->minus(BigDecimal::of(self::existencia($mat->id)));
            if ($diferencia->isZero()) {
                return null;
            }

            return self::guardar($mat, 'AJUSTE', 'CONTEO_FISICO', $diferencia, null, $nota);
        });
    }

    /** Mínimo y ubicación del material (en su unidad). */
    public static function minimo(int $materialId, string $minimo, ?string $ubicacion): void
    {
        $min = self::numero($minimo === '' ? '0' : $minimo, 'El mínimo', true);
        $mat = self::material($materialId);
        DB::transaction(function () use ($mat, $min, $ubicacion) {
            Journal::firmar(config('sula.usuario'));
            InventarioMaterial::updateOrCreate(['material_id' => $mat->id], ['minimo' => (string) $min, 'ubicacion' => trim((string) $ubicacion) ?: null]);
        });
    }

    // ------------------------------------------------------------------
    // Retazos
    // ------------------------------------------------------------------

    public static function retazoNuevo(int $materialId, string $largo, ?string $ancho = null, ?string $ubicacion = null, ?string $nota = null, ?int $matrizOrigen = null): InventarioRetazo
    {
        $mat = self::material($materialId);
        $l = self::positivo($largo, 'El largo');
        $a = $ancho !== null && trim($ancho) !== '' ? self::positivo($ancho, 'El ancho') : null;
        if (self::esLamina($mat) && ! $a) {
            throw new ErrorInventario('Un retazo de lámina necesita largo y ancho.');
        }

        return DB::transaction(function () use ($mat, $l, $a, $ubicacion, $nota, $matrizOrigen) {
            Journal::firmar(config('sula.usuario'));

            return InventarioRetazo::create([
                'material_id' => $mat->id, 'largo_mm' => (string) $l, 'ancho_mm' => $a ? (string) $a : null,
                'estado' => 'DISPONIBLE', 'matriz_origen_id' => $matrizOrigen, 'ubicacion' => trim((string) $ubicacion) ?: null,
                'nota' => trim((string) $nota) ?: null, 'registrado_por' => config('sula.usuario'),
            ]);
        });
    }

    public static function desechar(int $retazoId, string $nota): void
    {
        if (trim($nota) === '') {
            throw new ErrorInventario('Escribe por qué se desecha el retazo.');
        }
        DB::transaction(function () use ($retazoId, $nota) {
            Journal::firmar(config('sula.usuario'));
            $r = InventarioRetazo::lockForUpdate()->find($retazoId) ?? throw new ErrorInventario('Ese retazo no existe.');
            if ($r->estado !== 'DISPONIBLE') {
                throw new ErrorInventario("El retazo {$r->codigo} está ".mb_strtolower($r->estado).': no se puede desechar.');
            }
            $r->update(['estado' => 'DESECHADO', 'nota' => trim(($r->nota ? $r->nota.' · ' : '').'Desechado: '.trim($nota))]);
        });
    }

    // ------------------------------------------------------------------
    // Existencias
    // ------------------------------------------------------------------

    /**
     * Existencias de lámina y tubo con presentaciones y estado (Agotado / Bajo mínimo / OK).
     *
     * @param  string|null  $clase  LAMINA · TUBO · null (las dos)
     * @param  string|null  $estado  bajo (agotado o bajo mínimo) · null
     */
    public static function existencias(?string $clase = null, ?string $buscar = null, ?string $estado = null): Collection
    {
        $q = InventarioExistencia::query()->orderBy('descripcion');
        if ($clase === 'LAMINA') {
            $q->whereIn('tipo_calculo', ['AREA', 'AREA_KG']);
        } elseif ($clase === 'TUBO') {
            $q->where('tipo_calculo', 'LINEAL');
        }
        if ($buscar = trim((string) $buscar)) {
            $q->where(fn ($w) => $w->where('clave', 'ilike', "%{$buscar}%")->orWhere('descripcion', 'ilike', "%{$buscar}%"));
        }
        $filas = $q->get()->map(fn (InventarioExistencia $e) => self::fila($e));

        return $estado === 'bajo' ? $filas->where('estado', '!=', 'OK')->values() : $filas;
    }

    /** Una fila de existencias lista para la pantalla. */
    public static function fila(InventarioExistencia $e): array
    {
        $esLamina = self::esLamina($e);
        $existencia = BigDecimal::of((string) $e->existencia);
        $minimo = BigDecimal::of((string) $e->minimo);
        $contenido = BigDecimal::of((string) $e->contenido);
        $presentaciones = $contenido->isPositive() ? $existencia->dividedBy($contenido, 0, RoundingMode::Floor)->toInt() : 0;
        $estado = $existencia->isLessThanOrEqualTo(0) ? 'AGOTADO' : ($existencia->isLessThan($minimo) ? 'BAJO' : 'OK');
        $falta = $estado !== 'OK' && $minimo->isPositive() && $contenido->isPositive()
            ? $minimo->minus($existencia)->dividedBy($contenido, 0, RoundingMode::Ceiling)->toInt() : 0;
        $nombrePres = $esLamina ? 'hojas' : 'barras';

        return [
            'material_id' => $e->material_id,
            'clave' => $e->clave,
            'descripcion' => $e->descripcion,
            'corto' => self::corto($e->descripcion, $e->calibre),
            'unidad' => $e->unidad,
            'contenido' => (string) $e->contenido,
            'presentacion' => $e->presentacion,
            'existencia' => (string) $existencia->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros(),
            'minimo' => (string) $minimo->toScale(4, RoundingMode::HalfUp)->strippedOfTrailingZeros(),
            'ubicacion' => $e->ubicacion,
            'ultimo_movimiento' => $e->ultimo_movimiento,
            'retazos' => (int) $e->retazos_disponibles,
            'es_lamina' => $esLamina,
            'presentaciones' => $presentaciones,
            'nombre_presentacion' => $nombrePres,
            'presentacion_texto' => "{$presentaciones} {$nombrePres}",
            'existencia_texto' => Formato::num((string) $existencia).' '.Formato::unidad($e->unidad)." · {$presentaciones} {$nombrePres}",
            'estado' => $estado,
            'falta_presentaciones' => $falta,
        ];
    }

    /** "LAMINA ROLADA EN FRIO CAL. 22" → "Cal. 22" · "PERFIL CUADRADO 3/4" → "Tubo 3/4"" */
    public static function corto(string $descripcion, ?int $calibre = null): string
    {
        if ($calibre) {
            return 'Cal. '.$calibre;
        }
        if (preg_match('/(\d+(?:\s+\d+\/\d+|\/\d+)?\s*")/u', $descripcion, $m)) {
            return 'Tubo '.trim($m[1]);
        }
        if (preg_match('/CAL(?:IBRE)?\.?\s*(\d{1,2})/iu', $descripcion, $m)) {
            return 'Cal. '.$m[1];
        }

        return mb_strimwidth($descripcion, 0, 18, '…');
    }

    // ------------------------------------------------------------------

    /** Corre $accion con el candado del material, en transacción y firmada. */
    private static function movimiento(int $materialId, callable $accion): mixed
    {
        $mat = self::material($materialId);

        return DB::transaction(function () use ($mat, $accion) {
            Journal::firmar(config('sula.usuario'));
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [self::CANDADO, $mat->id]);

            return $accion($mat);
        });
    }

    private static function guardar(Material $mat, string $tipo, string $motivo, BigDecimal $cantidad, ?string $referencia, ?string $nota, ?int $matrizId = null): InventarioMovimiento
    {
        return InventarioMovimiento::create([
            'material_id' => $mat->id, 'tipo' => $tipo, 'motivo' => $motivo,
            'cantidad' => (string) $cantidad->toScale(4, RoundingMode::HalfUp),
            'referencia' => trim((string) $referencia) ?: null, 'matriz_id' => $matrizId,
            'nota' => trim((string) $nota) ?: null, 'registrado_por' => config('sula.usuario') ?: 'sistema',
        ]);
    }

    private static function material(int $id): Material
    {
        $mat = Material::find($id) ?? throw new ErrorInventario('Ese material no existe.');
        if (! self::controla($mat)) {
            throw new ErrorInventario('Inventarios solo controla lámina y tubo.');
        }

        return $mat;
    }

    private static function positivo(string $v, string $que): BigDecimal
    {
        $n = self::numero($v, $que, false);
        if (! $n->isPositive()) {
            throw new ErrorInventario("{$que} debe ser mayor que 0.");
        }

        return $n;
    }

    private static function numero(string $v, string $que, bool $ceroValido): BigDecimal
    {
        $s = str_replace(',', '', trim($v));
        if (! is_numeric($s) || (float) $s < 0 || (! $ceroValido && (float) $s == 0)) {
            throw new ErrorInventario("{$que} debe ser un número ".($ceroValido ? 'de 0 o más.' : 'mayor que 0.'));
        }

        return BigDecimal::of($s);
    }
}
