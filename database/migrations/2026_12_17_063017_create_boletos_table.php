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
        Schema::create('boletos', function (Blueprint $table) {
            $table->id('id_boleto');
            $table->foreignId('id_reserva')
                ->constrained('reservas', 'id_reserva')
                ->cascadeOnDelete();
            $table->foreignId('id_pasajero')
                ->unique()
                ->constrained('pasajeros', 'id_pasajero')
                ->cascadeOnDelete();
            $table->foreignId('id_tarifa')
                ->constrained('tarifas', 'id_tarifa')
                ->restrictOnDelete();
            $table->string('codigo_boleto', 40)->unique(); // Contenido del codigo QR
            $table->decimal('precio', 10, 2);
            $table->string('estado_boleto', 25)->default('Pendiente'); // Pendiente, Emitido, Usado, Anulado
            $table->dateTime('fecha_emision')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('boletos');
    }
};
