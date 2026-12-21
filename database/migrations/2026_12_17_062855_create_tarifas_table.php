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
        Schema::create('tarifas', function (Blueprint $table) {
            $table->id('id_tarifa');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->restrictOnDelete();
            $table->string('tipo_pasajero', 30); // Adulto, Nino, Tercera edad, Discapacidad, Estudiante
            $table->decimal('precio', 10, 2);
            $table->date('fecha_inicio_vigencia');
            $table->date('fecha_fin_vigencia')->nullable();
            $table->boolean('activa')->default(true);
            $table->timestamps();

            $table->index(['id_ruta', 'tipo_pasajero', 'activa']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('tarifas');
    }
};
