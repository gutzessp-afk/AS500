<?php

namespace App\Support;

use Illuminate\Database\LostConnectionDetector;
use Throwable;

/**
 * La conexión a Neon es persistente (se reusa entre peticiones, ver config/database.php).
 * Si Neon se duerme o la red se corta, la conexión guardada ya no sirve: con estos mensajes
 * Laravel entiende que se perdió, se vuelve a conectar y repite la consulta (en vez de un error 500).
 * Los de Laravel ya cubren "server closed the connection unexpectedly", "SSL SYSCALL error"…
 */
class DetectorConexionPerdida extends LostConnectionDetector
{
    public function causedByLostConnection(Throwable $e): bool
    {
        return parent::causedByLostConnection($e) || str_contains($e->getMessage(), 'could not receive data from server')
            || str_contains($e->getMessage(), 'could not send data to server')
            || str_contains($e->getMessage(), 'terminating connection due to administrator command')
            || str_contains($e->getMessage(), 'No route to host');
    }
}
