<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un sobrante reusable (uno por uno). Su código R-00012 se calcula, no se guarda. */
class InventarioRetazo extends Model
{
    use OlvidaTablero;

    protected $table = 'inventario_retazos';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];

    protected $appends = ['codigo'];

    public function getCodigoAttribute(): string
    {
        return 'R-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function matrizOrigen(): BelongsTo
    {
        return $this->belongsTo(MatrizCorte::class, 'matriz_origen_id');
    }

    public function matrizUso(): BelongsTo
    {
        return $this->belongsTo(MatrizCorte::class, 'matriz_uso_id');
    }
}
