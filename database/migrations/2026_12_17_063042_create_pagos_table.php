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
        Schema::create('pagos', function (Blueprint $table) {
            $table->id('id_pago');
            $table->foreignId('id_reserva')
                ->constrained('reservas', 'id_reserva')
                ->restrictOnDelete();
            $table->foreignId('id_usuario')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete(); // Usuario que registro el pago
            $table->decimal('monto', 10, 2);
            $table->string('metodo_pago', 30); // Efectivo, Tarjeta, Transferencia
            $table->string('referencia_transaccion', 80)->nullable()->unique();
            $table->string('estado_pago', 25)->default('Pendiente'); // Pendiente, Aprobado, Rechazado
            $table->dateTime('fecha_pago')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
