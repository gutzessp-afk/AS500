<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un renglón del pedido: clave del modelo, cuántos y con qué matriz aprobada se fabrica. */
class PedidoPartida extends Model
{
    use OlvidaTablero;

    protected $table = 'pedido_partidas';

    public $timestamps = false;

    protected $guarded = ['id'];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function matriz(): BelongsTo
    {
        return $this->belongsTo(Matriz::class);
    }
}
