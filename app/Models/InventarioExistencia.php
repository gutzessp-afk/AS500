<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Existencia de un material (vista inventario_existencias = suma de movimientos). Solo lectura. */
class InventarioExistencia extends Model
{
    protected $table = 'inventario_existencias';

    protected $primaryKey = 'material_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['ultimo_movimiento' => 'datetime'];
    }
}
