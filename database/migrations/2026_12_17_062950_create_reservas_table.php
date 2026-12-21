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
        Schema::create('reservas', function (Blueprint $table) {
            $table->id('id_reserva');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')
                ->restrictOnDelete();
            $table->foreignId('id_viaje')
                ->constrained('viajes', 'id_viaje')
                ->restrictOnDelete();
            $table->string('codigo_reserva', 20)->unique();
            $table->unsignedInteger('cantidad_pasajeros');
            $table->decimal('monto_total', 10, 2)->default(0);
            $table->string('estado_reserva', 25)->default('Pendiente'); // Pendiente, Confirmada, Cancelada
            $table->dateTime('fecha_expiracion')->nullable();
            $table->timestamps();

            $table->index(['id_usuario', 'estado_reserva']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservas');
    }
};
