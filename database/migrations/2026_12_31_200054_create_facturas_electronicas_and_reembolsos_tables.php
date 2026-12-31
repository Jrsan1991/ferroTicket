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
        Schema::create('facturas_electronicas', function (Blueprint $table) {
            $table->id('id_factura');
            $table->foreignId('id_reserva')
                ->unique()
                ->constrained('reservas', 'id_reserva')
                ->restrictOnDelete();
            $table->string('ambiente', 1); // 1 pruebas, 2 producción
            $table->string('establecimiento', 3);
            $table->string('punto_emision', 3);
            $table->unsignedBigInteger('secuencial');
            $table->string('clave_acceso', 49)->unique();
            $table->string('tipo_identificacion', 15);
            $table->string('identificacion', 20);
            $table->string('razon_social', 300);
            $table->string('direccion', 300)->nullable();
            $table->string('correo', 150)->nullable();
            $table->decimal('total_sin_impuestos', 10, 2);
            $table->decimal('total_descuento', 10, 2);
            $table->decimal('porcentaje_impuesto', 5, 2);
            $table->decimal('monto_impuesto', 10, 2);
            $table->decimal('importe_total', 10, 2);
            $table->string('estado', 15)->default('Pendiente'); // Pendiente, Autorizada, Rechazada
            $table->boolean('simulada')->default(false); // Autorizada sin validez tributaria
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->dateTime('proximo_intento_en')->nullable();
            $table->string('numero_autorizacion', 49)->nullable();
            $table->dateTime('autorizada_en')->nullable();
            $table->string('mensaje', 500)->nullable();
            $table->longText('xml');
            $table->dateTime('fecha_emision');
            $table->timestamps();

            $table->unique(['ambiente', 'establecimiento', 'punto_emision', 'secuencial'], 'facturas_numero_unique');
            $table->index(['estado', 'proximo_intento_en']);
        });

        Schema::create('reembolsos', function (Blueprint $table) {
            $table->id('id_reembolso');
            $table->foreignId('id_reserva')
                ->constrained('reservas', 'id_reserva')
                ->restrictOnDelete();
            $table->foreignId('id_transaccion')
                ->nullable()
                ->constrained('transacciones_pago', 'id_transaccion')
                ->restrictOnDelete(); // Nulo cuando se cobró fuera de la pasarela
            $table->decimal('monto', 10, 2);
            $table->string('motivo', 200);
            $table->string('estado', 15)->default('Pendiente'); // Pendiente, Procesado, Rechazado
            $table->string('referencia', 80)->nullable();
            $table->string('observacion', 200)->nullable();
            $table->foreignId('solicitado_por')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete(); // Nulo cuando lo generó el sistema
            $table->foreignId('resuelto_por')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete();
            $table->dateTime('resuelto_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
            $table->index('id_reserva');
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('reembolsos');
        Schema::dropIfExists('facturas_electronicas');
    }
};
