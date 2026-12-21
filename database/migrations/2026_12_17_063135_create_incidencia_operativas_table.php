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
        Schema::create('incidencias_operativas', function (Blueprint $table) {
            $table->id('id_incidencia');
            $table->foreignId('id_viaje')
                ->nullable()
                ->constrained('viajes', 'id_viaje')
                ->nullOnDelete();
            $table->foreignId('id_usuario')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete(); // Usuario que reporto la incidencia
            $table->string('tipo_incidencia', 50); // Mecanica, Seguridad, Clima, Pasajero, Otra
            $table->text('descripcion');
            $table->string('nivel_gravedad', 20)->default('Media'); // Baja, Media, Alta, Critica
            $table->string('estado_incidencia', 25)->default('Abierta'); // Abierta, En atencion, Resuelta
            $table->dateTime('fecha_reporte');
            $table->dateTime('fecha_resolucion')->nullable();
            $table->timestamps();

            $table->index(['estado_incidencia', 'nivel_gravedad']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('incidencias_operativas');
    }
};
