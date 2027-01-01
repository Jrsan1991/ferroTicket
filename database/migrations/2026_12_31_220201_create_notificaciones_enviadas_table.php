<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de cada correo despachado a un pasajero (RF-06.4): a quién, cuándo lo aceptó el
 * servidor, cuántas veces se intentó y por qué falló.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones_enviadas', function (Blueprint $table) {
            $table->id('id_envio');
            $table->string('tipo', 20); // Boleto, Factura, Cambio, Alerta
            $table->string('canal', 10)->default('Email');
            $table->string('destinatario');
            $table->string('asunto');
            $table->foreignId('id_reserva')->nullable()->constrained('reservas', 'id_reserva')->nullOnDelete();
            $table->foreignId('id_boleto')->nullable()->constrained('boletos', 'id_boleto')->nullOnDelete();
            $table->foreignId('id_incidencia')->nullable()
                ->constrained('incidencias_operativas', 'id_incidencia')->nullOnDelete();
            $table->json('datos')->nullable();
            $table->string('estado', 10)->default('Pendiente'); // Pendiente, Enviado, Fallido
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->string('ultimo_error', 500)->nullable();
            // Identificador con el que el servidor de correo acusó recibo.
            $table->string('id_mensaje')->nullable();
            $table->dateTime('enviado_en')->nullable();
            $table->dateTime('proximo_intento_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'proximo_intento_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones_enviadas');
    }
};
