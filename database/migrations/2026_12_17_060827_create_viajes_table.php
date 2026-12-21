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
        Schema::create('viajes', function (Blueprint $table) {
            $table->id('id_viaje');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->restrictOnDelete();
            $table->dateTime('fecha_hora_salida');
            $table->dateTime('fecha_hora_llegada')->nullable();
            $table->unsignedInteger('capacidad_total');
            $table->unsignedInteger('asientos_disponibles');
            $table->decimal('precio_base', 10, 2)->default(0);
            $table->string('estado_viaje', 25)->default('Programado');
            $table->timestamps();

            $table->index(['id_ruta', 'fecha_hora_salida']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('viajes');
    }
};
