<?php

namespace App\Models;

use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pedido de un cliente (v0.7): se sube el PDF, se revisan las partidas y se libera a producción.
 * Estados en BD: NUEVO → LIBERADO ("En producción") → TERMINADO · CANCELADO. "Atrasado" se calcula.
 */
class Pedido extends Model
{
    use OlvidaTablero;

    protected $table = 'pedidos';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'entrega' => 'date',
            'foto' => 'array',
            'avisos' => 'array',
            'liberado_en' => 'datetime',
            'terminado_en' => 'datetime',
            'creado_en' => 'datetime',
        ];
    }

    public function partidas(): HasMany
    {
        return $this->hasMany(PedidoPartida::class)->orderBy('orden')->orderBy('id');
    }

    /** Entrega vencida y sin terminar. Sin fecha nunca está atrasado. */
    public function atrasado(): bool
    {
        return $this->entrega !== null && in_array($this->estado, ['NUEVO', 'LIBERADO'], true) && $this->entrega->lt(today());
    }

    /** El estado que se muestra (Atrasado le gana a Nuevo / En producción). */
    public function estadoVisible(): string
    {
        return $this->atrasado() ? 'ATRASADO' : $this->estado;
    }
}
