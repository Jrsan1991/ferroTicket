<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Las reglas guardan el descuento de cada categoría con su historial de vigencia,
     * y cada boleto conserva el porcentaje que se le aplicó.
     */
    public function up(): void
    {
        Schema::create('reglas_descuento', function (Blueprint $table) {
            $table->id('id_regla');
            $table->string('tipo_pasajero', 30);
            $table->decimal('porcentaje', 5, 2);
            $table->string('requisito')->nullable();
            $table->date('fecha_inicio_vigencia');
            $table->date('fecha_fin_vigencia')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->index(['tipo_pasajero', 'activa']);
        });

        Schema::table('boletos', function (Blueprint $table) {
            $table->decimal('porcentaje_descuento', 5, 2)->default(0)->after('precio');
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('boletos', function (Blueprint $table) {
            $table->dropColumn('porcentaje_descuento');
        });

        Schema::dropIfExists('reglas_descuento');
    }
};
