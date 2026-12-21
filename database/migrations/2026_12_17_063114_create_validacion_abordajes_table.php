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
        Schema::create('validaciones_abordaje', function (Blueprint $table) {
            $table->id('id_validacion');
            $table->foreignId('id_boleto')
                ->constrained('boletos', 'id_boleto')
                ->restrictOnDelete();
            $table->foreignId('id_usuario')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete(); // Personal de control que valido
            $table->string('estacion', 80);
            $table->string('resultado', 20); // Aprobado, Rechazado
            $table->text('observacion')->nullable();
            $table->dateTime('fecha_hora_validacion');
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('validaciones_abordaje');
    }
};
