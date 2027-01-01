<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reportes que se envían solos por correo (RF-08.3): la programación y cada corrida.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reportes_programados', function (Blueprint $table) {
            $table->id('id_programado');
            $table->foreignId('id_usuario')->constrained('usuarios', 'id_usuario')->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->string('frecuencia', 10); // diaria, semanal, mensual
            $table->string('hora', 5); // HH:MM de Ecuador
            $table->unsignedTinyInteger('dia_semana')->nullable(); // 1 lunes ... 7 domingo
            $table->unsignedTinyInteger('dia_mes')->nullable();
            $table->string('expresion_cron', 40);
            $table->string('formato', 4); // pdf, xlsx, json
            $table->json('destinatarios');
            $table->json('filtros')->nullable();
            $table->boolean('activo')->default(true);
            $table->dateTime('proximo_envio_en')->nullable();
            $table->dateTime('ultimo_envio_en')->nullable();
            $table->timestamps();

            $table->index(['activo', 'proximo_envio_en']);
        });

        Schema::create('ejecuciones_reporte', function (Blueprint $table) {
            $table->id('id_ejecucion');
            $table->foreignId('id_programado')->constrained('reportes_programados', 'id_programado')->cascadeOnDelete();
            $table->dateTime('programada_para');
            $table->date('periodo_desde');
            $table->date('periodo_hasta');
            $table->string('estado', 10)->default('Pendiente'); // Pendiente, Enviado, Fallido
            $table->unsignedTinyInteger('intentos')->default(0);
            // A quién se le debe y cuándo lo aceptó el servidor.
            $table->json('entregas');
            $table->string('nombre_archivo', 120)->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->string('huella', 64)->nullable();
            $table->string('error', 500)->nullable();
            $table->dateTime('proximo_intento_en')->nullable();
            $table->dateTime('terminada_en')->nullable();
            $table->timestamps();

            // Una corrida no puede duplicarse.
            $table->unique(['id_programado', 'programada_para']);
            $table->index(['estado', 'proximo_intento_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ejecuciones_reporte');
        Schema::dropIfExists('reportes_programados');
    }
};
