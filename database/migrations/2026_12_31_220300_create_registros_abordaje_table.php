<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Abordajes (RF-07.1 y RF-07.2): un registro por boleto embarcado, que la base no deja
 * repetir, y la procedencia de cada lectura, con o sin conexión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_abordaje', function (Blueprint $table) {
            $table->id('id_registro');
            $table->foreignId('id_boleto')->unique()->constrained('boletos', 'id_boleto')->restrictOnDelete();
            $table->foreignId('id_viaje')->constrained('viajes', 'id_viaje')->restrictOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('estacion', 80);
            $table->dateTime('fecha_hora_abordaje');
            $table->string('origen', 20)->default('En linea'); // En linea, Sin conexion
            $table->string('id_dispositivo', 64)->nullable();
            // Cuándo llegó al servidor un abordaje hecho sin conexión.
            $table->dateTime('sincronizado_en')->nullable();
            $table->index(['id_viaje', 'fecha_hora_abordaje']);
        });

        Schema::table('validaciones_abordaje', function (Blueprint $table) {
            // Identifica la lectura en el dispositivo: reenviarla no la registra dos veces.
            $table->string('id_local', 64)->nullable()->unique();
            $table->string('origen', 20)->default('En linea');
            $table->string('id_dispositivo', 64)->nullable();
        });

        // Los abordajes anteriores a esta tabla salen de la primera validación aprobada.
        DB::statement(<<<'SQL'
            INSERT INTO registros_abordaje (id_boleto, id_viaje, id_usuario, estacion, fecha_hora_abordaje, origen)
            SELECT validaciones_abordaje.id_boleto, boletos.id_viaje, validaciones_abordaje.id_usuario,
                   validaciones_abordaje.estacion, validaciones_abordaje.fecha_hora_validacion, 'En linea'
            FROM validaciones_abordaje
            INNER JOIN boletos ON boletos.id_boleto = validaciones_abordaje.id_boleto
            WHERE validaciones_abordaje.id_validacion IN (
                SELECT MIN(id_validacion) FROM validaciones_abordaje WHERE resultado = 'Aprobado' GROUP BY id_boleto
            )
        SQL);
    }

    public function down(): void
    {
        Schema::table('validaciones_abordaje', function (Blueprint $table) {
            $table->dropUnique(['id_local']);
        });
        Schema::table('validaciones_abordaje', function (Blueprint $table) {
            $table->dropColumn(['id_local', 'origen', 'id_dispositivo']);
        });
        Schema::dropIfExists('registros_abordaje');
    }
};
