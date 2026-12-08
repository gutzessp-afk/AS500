<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Tabla de calibres de lámina: kg/m² y peso de la hoja 4×8. */
class Calibre extends Model
{
    use OlvidaTablero;

    protected $table = 'calibres';

    protected $primaryKey = 'calibre';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /** calibre => kg/m², en caché una hora (los calibres casi no cambian; se borra al guardar uno). */
    public static function kgPorM2(): array
    {
        return Cache::remember('calibres:kg_m2', 3600, fn () => static::query()->pluck('kg_m2', 'calibre')->all());
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('calibres:kg_m2'));
        static::deleted(fn () => Cache::forget('calibres:kg_m2'));
    }
}
