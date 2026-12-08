<?php

namespace App\Models;

use App\Matriz\CalculoMatriz;
use App\Models\Concerns\OlvidaTablero;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Matriz de corte de ingeniería de UN modelo (v0.7): la que se sube en PDF o Excel, se revisa y se aprueba.
 * Estados en BD: BORRADOR / EN_REVISION ("Por revisar") → APROBADA · REEMPLAZADA.
 * Las piezas viven en "datos": subensambles → piezas → áreas (TUBO, LASER, LAMINA, TROQUEL, DOBLEZ, ALAMBRON, SOLDAR).
 */
class Matriz extends Model
{
    use OlvidaTablero;

    protected $table = 'matrices_ingenieria';

    const CREATED_AT = 'creado_en';

    const UPDATED_AT = 'actualizado_en';

    protected $guarded = ['id'];

    /** Cálculo de esta petición (no se recalcula varias veces). */
    private ?array $calculo = null;

    protected function casts(): array
    {
        return [
            'datos' => 'array',
            'avisos' => 'array',
            'aprobada_en' => 'datetime',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class);
    }

    public function editable(): bool
    {
        return in_array($this->estado, ['BORRADOR', 'EN_REVISION'], true);
    }

    /** Piezas, minutos y horas por mueble (ver CalculoMatriz). */
    public function calculo(): array
    {
        return $this->calculo ??= CalculoMatriz::calcular($this->datos ?? [], CalculoMatriz::areas());
    }

    public function olvidarCalculo(): void
    {
        $this->calculo = null;
    }
}
