<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Nuevo origen de despiece: LECTOR = leído del plano SIN IA (tablas y cuadro de datos).
 * En PostgreSQL basta con cambiar el CHECK: los datos y la auditoría se quedan igual.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE despieces DROP CONSTRAINT IF EXISTS despieces_origen_check;
ALTER TABLE despieces ADD CONSTRAINT despieces_origen_check
    CHECK (origen IN ('IA', 'MANUAL', 'COPIA', 'LECTOR'));
SQL);
    }

    public function down(): void
    {
        // No se cambian datos en silencio: si ya hay despieces leídos sin IA, se detiene
        $n = DB::table('despieces')->where('origen', 'LECTOR')->count();
        if ($n > 0) {
            throw new RuntimeException(
                "No se puede deshacer: hay {$n} despieces con origen LECTOR. ".
                'Cámbialos o bórralos antes de regresar esta migración.'
            );
        }

        DB::unprepared(<<<'SQL'
ALTER TABLE despieces DROP CONSTRAINT IF EXISTS despieces_origen_check;
ALTER TABLE despieces ADD CONSTRAINT despieces_origen_check
    CHECK (origen IN ('IA', 'MANUAL', 'COPIA'));
SQL);
    }
};
