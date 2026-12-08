<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un modelo (plano) dentro de una matriz: con qué despiece aprobado y cuántos muebles van. */
class MatrizModelo extends Model
{
    use OlvidaTablero;

    protected $table = 'matriz_modelos';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class);
    }

    public function despiece(): BelongsTo
    {
        return $this->belongsTo(Despiece::class);
    }

    public function matriz(): BelongsTo
    {
        return $this->belongsTo(MatrizCorte::class, 'matriz_id');
    }
}
