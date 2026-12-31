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
        Schema::create('intentos_acceso', function (Blueprint $table) {
            $table->id('id_intento');
            $table->foreignId('id_usuario')
                ->nullable() // Los intentos con un correo que no existe también se registran.
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete();
            $table->string('email')->index();
            $table->string('direccion_ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->boolean('exitoso');
            $table->string('motivo')->nullable();
            $table->timestamp('bloqueado_hasta')->nullable(); // Solo en el intento que provocó el bloqueo.
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('consentimientos_lopdp', function (Blueprint $table) {
            $table->id('id_consentimiento');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')
                ->cascadeOnDelete();
            $table->string('version', 20);
            $table->string('direccion_ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('aceptado_en');
            $table->unique(['id_usuario', 'version']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('consentimientos_lopdp');
        Schema::dropIfExists('intentos_acceso');
    }
};
