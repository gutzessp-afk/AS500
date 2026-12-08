<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Un modelo de la matriz puede entrar SIN despiece todavía ("Falta leer el despiece").
 * En el borrador la matriz usa el despiece vigente del plano (aprobado, o el más nuevo);
 * al EMITIR se exige que todos estén aprobados y aquí queda el id del aprobado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('matriz_modelos', function (Blueprint $t) {
            $t->bigInteger('despiece_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Solo regresa si ningún modelo quedó sin despiece (si no, falla y no borra nada)
        Schema::table('matriz_modelos', function (Blueprint $t) {
            $t->bigInteger('despiece_id')->nullable(false)->change();
        });
    }
};
