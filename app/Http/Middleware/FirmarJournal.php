<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le dice a PostgreSQL quién está haciendo los cambios de esta petición.
 * El trigger de auditoría lo lee con current_setting('app.usuario') y lo
 * guarda en la columna "usuario" del journal.
 * (Mientras no hay login, el usuario viene de SULA_USUARIO en el .env)
 *
 * Ojo: la conexión es persistente (se reusa entre peticiones). Si algún día una petición web
 * firma con otro usuario, este middleware lo vuelve a poner en cada petición.
 */
class FirmarJournal
{
    public function handle(Request $request, Closure $next): Response
    {
        // La conexión ya nace firmada con SULA_USUARIO (server_options en config/database.php),
        // así que solo se gasta la ida y vuelta a Neon si el usuario de esta petición es otro.
        $deArranque = config('database.connections.pgsql.server_options')['app.usuario'] ?? null;
        if (DB::getDriverName() === 'pgsql' && config('sula.usuario') !== $deArranque) {
            DB::statement("SELECT set_config('app.usuario', ?, false)", [config('sula.usuario')]);
        }

        return $next($request);
    }
}
