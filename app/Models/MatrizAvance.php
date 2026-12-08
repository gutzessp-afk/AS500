<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;

/** Piezas hechas de un código de pieza (0007-02-01) en una matriz emitida. */
class MatrizAvance extends Model
{
    use OlvidaTablero;

    protected $table = 'matriz_avance';

    const CREATED_AT = null;

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];
}
