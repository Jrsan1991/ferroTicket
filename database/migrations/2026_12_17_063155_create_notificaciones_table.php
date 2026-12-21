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
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id('id_notificacion');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')
                ->cascadeOnDelete();
            $table->string('titulo', 120);
            $table->text('mensaje');
            $table->string('tipo', 30)->default('General'); // General, Reserva, Pago, Viaje, Incidencia
            $table->string('canal', 20)->default('Sistema'); // Sistema, Email, SMS
            $table->boolean('leida')->default(false);
            $table->dateTime('fecha_lectura')->nullable();
            $table->timestamps();

            $table->index(['id_usuario', 'leida']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
