<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Un asiento solo admite una retención a la vez: el índice único lo garantiza
     * aunque dos compradores lo pidan en el mismo instante.
     */
    public function up(): void
    {
        Schema::create('reservas_temporales', function (Blueprint $table) {
            $table->id('id_temporal');
            $table->string('token', 40)->index(); // Agrupa los asientos que retiene un mismo comprador
            $table->foreignId('id_viaje')
                ->constrained('viajes', 'id_viaje')
                ->cascadeOnDelete();
            $table->foreignId('id_asiento')
                ->unique()
                ->constrained('inventario_asientos', 'id_asiento')
                ->cascadeOnDelete();
            $table->foreignId('id_usuario')
                ->nullable()
                ->constrained('usuarios', 'id_usuario')
                ->nullOnDelete();
            $table->string('direccion_ip', 45)->nullable()->index();
            $table->dateTime('expira_en')->index();
            $table->timestamps();

            $table->index(['id_viaje', 'expira_en']);
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservas_temporales');
    }
};
