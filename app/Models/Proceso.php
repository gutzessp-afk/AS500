<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use App\Support\Tablero;
use Illuminate\Database\Eloquent\Model;

/** Un área del piso (Tubo, Láser, Lámina, Troquel, Doblez, Alambrón…) con su tiempo estándar por pieza. */
class Proceso extends Model
{
    use OlvidaTablero;

    protected $table = 'procesos';

    const CREATED_AT = null;

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** Catálogo para cálculos: clave → [id, nombre, color, segundos (texto o null)], en su orden. */
    /** Todos los procesos (encendidos y apagados) en una sola consulta, en caché (se borra al guardar uno). */
    private static function todos(): array
    {
        return Tablero::recordar('procesos:todos', fn () => self::query()->orderBy('orden')->orderBy('id')->get()
            ->map(fn (self $p) => [
                'id' => $p->id,
                'clave' => $p->clave,
                'nombre' => $p->nombre,
                'color' => $p->color,
                'segundos' => $p->segundos_por_pieza !== null ? (string) $p->segundos_por_pieza : null,
                'activo' => (bool) $p->activo,
            ])->all());
    }

    /** clave => [id, nombre, color, segundos]. */
    public static function catalogo(bool $soloActivos = true): array
    {
        return collect(self::todos())->filter(fn ($p) => ! $soloActivos || $p['activo'])
            ->mapWithKeys(fn ($p) => [$p['clave'] => ['id' => $p['id'], 'nombre' => $p['nombre'], 'color' => $p['color'], 'segundos' => $p['segundos']]])
            ->all();
    }

    /** id => clave de todos los procesos (también los apagados). */
    public static function claves(): array
    {
        return array_column(self::todos(), 'clave', 'id');
    }
}
