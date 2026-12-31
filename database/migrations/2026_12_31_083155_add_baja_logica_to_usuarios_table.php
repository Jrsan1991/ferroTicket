<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Las cuentas se desactivan en lugar de eliminarse para conservar su historial.
     * El índice compuesto atiende el listado filtrado por rol y estado.
     */
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->boolean('activo')->default(true);
            $table->timestamp('fecha_baja')->nullable();
            $table->string('motivo_baja')->nullable();

            $table->index(['id_rol', 'activo']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropIndex(['id_rol', 'activo']);
            $table->dropColumn(['activo', 'fecha_baja', 'motivo_baja']);
        });
    }
};
