<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Índices para lo que crece con el uso (revisado con EXPLAIN ANALYZE el 2026-12-04).
 * Hoy todas las consultas tardan < 2 ms en el servidor; la lentitud era la ida y vuelta a Neon.
 * El journal ("eventos") recibe un renglón por cada cambio, así que es la tabla que más va a crecer:
 *   - Actividad reciente del Inicio: WHERE tabla IN (…) ORDER BY id DESC LIMIT 30
 *   - Avance por día:                WHERE tabla = 'matriz_avance' AND ocurrido_en >= …
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eventos', function (Blueprint $t) {
            $t->rawIndex('tabla, id DESC', 'idx_eventos_tabla_id');
            $t->index(['tabla', 'ocurrido_en'], 'idx_eventos_tabla_fecha');
        });
    }

    public function down(): void
    {
        Schema::table('eventos', function (Blueprint $t) {
            $t->dropIndex('idx_eventos_tabla_id');
            $t->dropIndex('idx_eventos_tabla_fecha');
        });
    }
};
