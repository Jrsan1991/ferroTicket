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
        Schema::create('tokens_mfa', function (Blueprint $table) {
            $table->id('id_token');
            $table->foreignId('id_usuario')
                ->constrained('usuarios', 'id_usuario')
                ->cascadeOnDelete();
            $table->string('codigo'); // Hash del código; el valor en claro solo viaja por correo.
            $table->timestamp('expira_en')->index();
            $table->timestamp('usado_en')->nullable();
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->string('direccion_ip', 45)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('tokens_mfa');
    }
};
