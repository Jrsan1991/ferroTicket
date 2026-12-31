<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Las frecuencias describen salidas recurrentes; cada viaje generado guarda de cuál proviene.
     */
    public function up(): void
    {
        Schema::create('frecuencias', function (Blueprint $table) {
            $table->id('id_frecuencia');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->restrictOnDelete();
            $table->string('convoy', 60);
            $table->string('hora_salida', 5); // HH:MM en la zona horaria del ferrocarril
            $table->unsignedSmallInteger('duracion_minutos');
            $table->json('dias_semana'); // 1 = lunes ... 7 = domingo
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->unsignedInteger('capacidad_total');
            $table->decimal('precio_base', 10, 2)->default(0);
            $table->timestamps();
            $table->index(['id_ruta', 'fecha_inicio']);
        });

        Schema::table('viajes', function (Blueprint $table) {
            $table->foreignId('id_frecuencia')
                ->nullable()
                ->constrained('frecuencias', 'id_frecuencia')
                ->nullOnDelete();
            $table->string('convoy', 60)->default('Convoy 1');
            $table->unique(['id_frecuencia', 'fecha_hora_salida']);
            $table->index(['convoy', 'fecha_hora_salida']);
        });

        $this->completarLlegadas();
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('viajes', function (Blueprint $table) {
            $table->dropUnique(['id_frecuencia', 'fecha_hora_salida']);
            $table->dropIndex(['convoy', 'fecha_hora_salida']);
            $table->dropConstrainedForeignId('id_frecuencia');
            $table->dropColumn('convoy');
        });

        Schema::dropIfExists('frecuencias');
    }

    /**
     * El control de solapamientos necesita la llegada: se estima para los viajes que no la tenían.
     */
    protected function completarLlegadas(): void
    {
        $duracion = config('ferrocarril.duracion_minutos');

        foreach (DB::table('viajes')->whereNull('fecha_hora_llegada')->get(['id_viaje', 'fecha_hora_salida']) as $viaje) {
            DB::table('viajes')->where('id_viaje', $viaje->id_viaje)->update([
                'fecha_hora_llegada' => CarbonImmutable::parse($viaje->fecha_hora_salida)->addMinutes($duracion)->toDateTimeString(),
            ]);
        }
    }
};
