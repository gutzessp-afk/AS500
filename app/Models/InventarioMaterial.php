<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;

/** Mínimo y ubicación en el almacén de un material de lámina o tubo. */
class InventarioMaterial extends Model
{
    use OlvidaTablero;

    protected $table = 'inventario_materiales';

    protected $primaryKey = 'material_id';

    public $incrementing = false;

    const CREATED_AT = null;

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = [];
}
