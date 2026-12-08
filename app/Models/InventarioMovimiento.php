<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una entrada, salida o ajuste de inventario. Inmutable: la base rechaza UPDATE y DELETE. */
class InventarioMovimiento extends Model
{
    use OlvidaTablero;

    protected $table = 'inventario_movimientos';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['creado_en' => 'datetime'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function matriz(): BelongsTo
    {
        return $this->belongsTo(MatrizCorte::class, 'matriz_id');
    }
}
