<?php

namespace App\Models;

use App\Matriz\ArmadorMatriz;
use App\Models\Concerns\OlvidaTablero;
use App\Support\Tablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Matriz de corte de un proyecto / pedido.
 * Estados: BORRADOR → EMITIDA → SURTIDA → CERRADA · CANCELADA.
 * Emitida (o después) se lee SIEMPRE de "contenido" (la foto congelada), nunca se recalcula.
 */
class MatrizCorte extends Model
{
    use OlvidaTablero;

    protected $table = 'matrices_corte';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    public const ESTADOS = [
        'BORRADOR' => 'Borrador',
        'EMITIDA' => 'Por surtir',
        'SURTIDA' => 'En producción',
        'CERRADA' => 'Cerrada',
        'CANCELADA' => 'Cancelada',
    ];

    protected $guarded = ['id'];

    /** Resultado de armar() en esta petición (para no recalcular un borrador varias veces). */
    private ?array $calculada = null;

    protected function casts(): array
    {
        return [
            'parametros' => 'array',
            'contenido' => 'array',
            'entrega' => 'date',
            'programada_para' => 'date',
            'emitida_en' => 'datetime',
            'surtida_en' => 'datetime',
            'cerrada_en' => 'datetime',
        ];
    }

    public function modelos(): HasMany
    {
        return $this->hasMany(MatrizModelo::class, 'matriz_id')->orderBy('orden')->orderBy('id');
    }

    public function avance(): HasMany
    {
        return $this->hasMany(MatrizAvance::class, 'matriz_id');
    }

    public function esBorrador(): bool
    {
        return $this->estado === 'BORRADOR';
    }

    /** ¿Ya tiene foto? (emitida, surtida o cerrada) */
    public function congelada(): bool
    {
        return $this->contenido !== null && ! in_array($this->estado, ['BORRADOR', 'CANCELADA'], true);
    }

    /** La matriz armada: la foto si está congelada; si es borrador (o cancelada sin foto), calculada en vivo. */
    public function resumen(): array
    {
        if ($this->congelada() || ($this->estado === 'CANCELADA' && $this->contenido)) {
            return $this->contenido;
        }

        // Borrador: se calcula una vez y se guarda en caché hasta que algo cambie
        // (cantidades, X, piezas, materiales, retazos, procesos → Tablero::olvidar()).
        return $this->calculada ??= Tablero::recordar(
            'matriz:'.$this->id.':'.$this->actualizado_en?->getTimestamp(),
            fn () => ArmadorMatriz::armar($this),
            600,
        );
    }

    /** Olvida el cálculo en vivo (después de cambiar cantidades o procesos). */
    public function recalcular(): void
    {
        $this->calculada = null;
    }

    /** Parámetros con los valores por defecto de config/sula.php para lo que falte. */
    public function parametros(): array
    {
        return ($this->parametros ?? []) + config('sula.matriz');
    }
}
