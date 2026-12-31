<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Ejecuta las migraciones.
     *
     * Las paradas pasan a ser registros ordenados: las rutas existentes conservan su origen,
     * sus paradas intermedias (antes texto separado por comas) y su destino.
     */
    public function up(): void
    {
        Schema::create('estaciones', function (Blueprint $table) {
            $table->id('id_estacion');
            $table->string('nombre', 80)->unique();
            $table->string('referencia', 160)->nullable();
            $table->string('estado', 25)->default('Activa');
            $table->timestamps();
        });

        Schema::create('ruta_paradas', function (Blueprint $table) {
            $table->id('id_ruta_parada');
            $table->foreignId('id_ruta')
                ->constrained('rutas_ferroviarias', 'id_ruta')
                ->cascadeOnDelete();
            $table->foreignId('id_estacion')
                ->constrained('estaciones', 'id_estacion')
                ->restrictOnDelete();
            $table->unsignedSmallInteger('orden');
            $table->unique(['id_ruta', 'orden']);
            $table->unique(['id_ruta', 'id_estacion']);
        });

        $this->convertirRutasExistentes();

        Schema::table('rutas_ferroviarias', function (Blueprint $table) {
            $table->dropColumn('paradas_intermedias');
        });
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::table('rutas_ferroviarias', function (Blueprint $table) {
            $table->text('paradas_intermedias')->nullable()->after('estacion_destino');
        });

        foreach (DB::table('rutas_ferroviarias')->pluck('id_ruta') as $idRuta) {
            $nombres = DB::table('ruta_paradas')
                ->join('estaciones', 'estaciones.id_estacion', '=', 'ruta_paradas.id_estacion')
                ->where('id_ruta', $idRuta)
                ->orderBy('orden')
                ->pluck('estaciones.nombre')
                ->all();

            // Las paradas intermedias son todas menos el origen y el destino.
            $intermedias = implode(', ', array_slice($nombres, 1, -1));

            DB::table('rutas_ferroviarias')
                ->where('id_ruta', $idRuta)
                ->update(['paradas_intermedias' => $intermedias ?: null]);
        }

        Schema::dropIfExists('ruta_paradas');
        Schema::dropIfExists('estaciones');
    }

    /**
     * Crea las estaciones y las paradas ordenadas de las rutas ya registradas.
     */
    protected function convertirRutasExistentes(): void
    {
        foreach (DB::table('rutas_ferroviarias')->orderBy('id_ruta')->get() as $ruta) {
            $nombres = collect([
                $ruta->estacion_origen,
                ...explode(',', (string) $ruta->paradas_intermedias),
                $ruta->estacion_destino,
            ])
                ->map(fn (string $nombre): string => Str::limit(Str::squish($nombre), 80, ''))
                ->filter()
                ->unique(fn (string $nombre): string => mb_strtolower($nombre))
                ->values();

            foreach ($nombres as $posicion => $nombre) {
                DB::table('ruta_paradas')->insert([
                    'id_ruta' => $ruta->id_ruta,
                    'id_estacion' => $this->idEstacion($nombre),
                    'orden' => $posicion + 1,
                ]);
            }
        }
    }

    /**
     * Busca la estación por nombre, sin distinguir mayúsculas, y la crea si no existe.
     */
    protected function idEstacion(string $nombre): int
    {
        $existente = DB::table('estaciones')
            ->get(['id_estacion', 'nombre'])
            ->first(fn (object $estacion): bool => mb_strtolower($estacion->nombre) === mb_strtolower($nombre));

        return $existente->id_estacion ?? DB::table('estaciones')->insertGetId(
            ['nombre' => $nombre, 'created_at' => now(), 'updated_at' => now()],
            'id_estacion',
        );
    }
};
