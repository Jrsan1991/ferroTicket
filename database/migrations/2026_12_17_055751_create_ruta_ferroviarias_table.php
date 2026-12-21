<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     */
    public function up(): void
    {
        Schema::create('rutas_ferroviarias', function (Blueprint $table) {
            $table->id('id_ruta');
            $table->string('codigo_ruta', 20)->unique();
            $table->string('nombre', 120);
            $table->string('estacion_origen', 80);
            $table->string('estacion_destino', 80);
            $table->text('paradas_intermedias')->nullable();
            $table->double('distancia_km')->default(0);
            $table->string('estado_ruta', 25)->default('Activa');
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('rutas_ferroviarias');
    }
};
