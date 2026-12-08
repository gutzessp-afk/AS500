<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una pieza de un subensamble. La cantidad es POR SUBENSAMBLE. */
class DespiecePieza extends Model
{
    use OlvidaTablero;

    protected $table = 'despiece_piezas';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['avisos' => 'array'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    /** Los procesos (las "X") de esta pieza. */
    public function procesos(): HasMany
    {
        return $this->hasMany(DespiecePiezaProceso::class, 'pieza_id');
    }
}
