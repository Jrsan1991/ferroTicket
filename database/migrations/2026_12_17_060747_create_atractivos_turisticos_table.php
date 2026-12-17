<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('atractivos_turisticos', function (Blueprint $table) {
            $table->id('id_atractivo');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->text('descripcion')->nullable();
            $table->string('ubicacion', 120)->nullable();
            $table->string('tipo_atractivo', 50)->nullable();
            $table->string('estado', 25)->default('Activo');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('atractivos_turisticos');
    }
};
