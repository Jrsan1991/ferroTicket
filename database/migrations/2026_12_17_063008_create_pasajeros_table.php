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
        Schema::create('pasajeros', function (Blueprint $table) {
            $table->id('id_pasajero');
            $table->foreignId('id_reserva')
                ->constrained('reservas', 'id_reserva')
                ->cascadeOnDelete();
            $table->string('nombre', 60);
            $table->string('apellido', 60);
            $table->string('identificacion', 20);
            $table->date('fecha_nacimiento')->nullable();
            $table->string('tipo_pasajero', 30); // Adulto, Nino, Tercera edad, Discapacidad, Estudiante
            $table->timestamps();

            $table->unique(['id_reserva', 'identificacion']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('pasajeros');
    }
};
