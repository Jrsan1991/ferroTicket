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
        Schema::create('atractivos_turisticos', function (Blueprint $table) {
            $table->id('id_atractivo');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->restrictOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('usuarios', 'id_usuario')->nullOnDelete();
            $table->string('nombre_emprendimiento', 120);
            $table->string('categoria', 50);
            $table->text('descripcion');
            $table->boolean('acreditado_oficial')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('atractivos_turisticos');
    }
};
