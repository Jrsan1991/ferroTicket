<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * El sí/no de acreditación pasa a ser un estado (Pendiente, Autorizado, Inactivo)
     * y se agregan la ubicación, el horario y las imágenes del emprendimiento.
     */
    public function up(): void
    {
        Schema::table('atractivos_turisticos', function (Blueprint $table) {
            $table->string('estado', 15)->default('Pendiente');
            $table->string('ubicacion', 160)->nullable();
            $table->string('horario', 160)->nullable();
            $table->json('imagenes')->nullable();
            $table->index(['estado', 'id_ruta']);
        });

        DB::table('atractivos_turisticos')->where('acreditado_oficial', true)->update(['estado' => 'Autorizado']);

        Schema::table('atractivos_turisticos', function (Blueprint $table) {
            $table->dropColumn('acreditado_oficial');
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('atractivos_turisticos', function (Blueprint $table) {
            $table->boolean('acreditado_oficial')->default(false);
        });

        DB::table('atractivos_turisticos')->where('estado', 'Autorizado')->update(['acreditado_oficial' => true]);

        Schema::table('atractivos_turisticos', function (Blueprint $table) {
            $table->dropIndex(['estado', 'id_ruta']);
            $table->dropColumn(['estado', 'ubicacion', 'horario', 'imagenes']);
        });
    }
};
