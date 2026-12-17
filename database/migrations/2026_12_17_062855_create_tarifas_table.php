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
        Schema::create('tarifas', function (Blueprint $table) {
            $table->id('id_tarifa');
            $table->foreignId('id_viaje')->constrained('viajes', 'id_viaje')->cascadeOnDelete();
            $table->string('tipo_pasajero', 30);
            $table->double('valor_base');
            $table->double('porcentaje_descuento')->default(0);
            $table->string('condicion_elegibilidad', 150)->nullable();
            $table->boolean('vigente')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tarifas');
    }
};
