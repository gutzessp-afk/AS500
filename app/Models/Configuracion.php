<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Configuración general (empresa, moneda, IVA). */
class Configuracion extends Model
{
    protected $table = 'configuracion';

    protected $primaryKey = 'clave';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = null;

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = [];

    /** Toda la tabla en memoria durante la petición: una sola consulta aunque se pidan varias claves. */
    private static ?array $todas = null;

    public static function valor(string $clave, ?string $porDefecto = null): ?string
    {
        static::$todas ??= static::query()->pluck('valor', 'clave')->all();

        return static::$todas[$clave] ?? $porDefecto;
    }

    protected static function booted(): void
    {
        static::saved(fn () => static::$todas = null);
        static::deleted(fn () => static::$todas = null);
    }
}
