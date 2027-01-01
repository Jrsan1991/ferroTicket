<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contingencias de un viaje (RF-07.3). La incidencia ya guardaba viaje, operador, causa,
 * hora y estado; se le añade qué pasó con la salida, las acciones tomadas y los boletos
 * afectados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidencias_operativas', function (Blueprint $table) {
            $table->string('tipo_contingencia', 20)->default('Novedad'); // Novedad, Retraso, Cancelacion
            $table->unsignedSmallInteger('minutos_retraso')->nullable();
            $table->text('acciones')->nullable();
        });

        Schema::create('incidencia_boletos', function (Blueprint $table) {
            $table->foreignId('id_incidencia')->constrained('incidencias_operativas', 'id_incidencia')->cascadeOnDelete();
            $table->foreignId('id_boleto')->constrained('boletos', 'id_boleto')->cascadeOnDelete();
            $table->primary(['id_incidencia', 'id_boleto']);
            $table->index('id_boleto');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidencia_boletos');
        Schema::table('incidencias_operativas', function (Blueprint $table) {
            $table->dropColumn(['tipo_contingencia', 'minutos_retraso', 'acciones']);
        });
    }
};
