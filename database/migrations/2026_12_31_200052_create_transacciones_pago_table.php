<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Cada intento de cobro en la pasarela. No se guarda ningún dato de la tarjeta:
     * solo nuestra referencia y el código de autorización que devuelve la pasarela.
     */
    public function up(): void
    {
        Schema::create('transacciones_pago', function (Blueprint $table) {
            $table->id('id_transaccion');
            $table->foreignId('id_reserva')
                ->constrained('reservas', 'id_reserva')
                ->restrictOnDelete();
            $table->foreignId('id_pago')
                ->nullable()
                ->constrained('pagos', 'id_pago')
                ->nullOnDelete(); // El pago que generó al aprobarse
            $table->string('pasarela', 20);
            $table->string('referencia', 40)->unique();
            $table->string('token_autorizacion', 80)->nullable()->unique();
            $table->decimal('monto', 10, 2);
            $table->string('estado', 15)->default('Iniciada'); // Iniciada, Aprobada, Rechazada, Abandonada
            $table->string('mensaje', 200)->nullable();
            $table->dateTime('expira_en');
            $table->dateTime('resuelta_en')->nullable();
            $table->timestamps();

            $table->index(['id_reserva', 'estado']);
            $table->index(['estado', 'created_at']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('transacciones_pago');
    }
};
