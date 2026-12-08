<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una "X" del Excel: la pieza pasa por este proceso (con tiempo propio opcional). */
class DespiecePiezaProceso extends Model
{
    use OlvidaTablero;

    protected $table = 'despiece_pieza_procesos';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    public function proceso(): BelongsTo
    {
        return $this->belongsTo(Proceso::class);
    }
}
