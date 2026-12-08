<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Quién firma los cambios en el journal.
 *
 * La auditoría la hace PostgreSQL: la función auditar('tabla') (migración del journal)
 * pone un trigger que lee current_setting('app.usuario') y lo guarda en "eventos".
 * Aquí solo se le dice a PostgreSQL quién está trabajando en esta conexión.
 *
 * Se usa en el middleware (cada petición web), en los jobs de la cola y en los comandos.
 */
class Journal
{
    public static function firmar(?string $usuario): void
    {
        $usuario = $usuario !== null && $usuario !== '' ? $usuario : null;

        // false = vale para toda la conexión (no solo la transacción actual)
        DB::statement("SELECT set_config('app.usuario', ?, false)", [$usuario ?? '']);
    }
}
