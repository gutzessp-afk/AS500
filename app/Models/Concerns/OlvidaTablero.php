<?php

namespace App\Models\Concerns;

use App\Support\Tablero;

/**
 * Al guardar o borrar el modelo se borran los indicadores en caché (Inicio, barra, Matriz corte)
 * y las matrices en borrador ya calculadas. Ver Tablero::olvidar().
 * Las escrituras masivas (->update() sobre una consulta) no disparan esto: esas llaman
 * Tablero::olvidar() a mano en su flujo.
 */
trait OlvidaTablero
{
    protected static function bootOlvidaTablero(): void
    {
        static::saved(fn () => Tablero::olvidar());
        static::deleted(fn () => Tablero::olvidar());
    }
}
