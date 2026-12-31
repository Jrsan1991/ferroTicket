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
     * Cada viaje tiene sus vagones y un registro por asiento. Los viajes existentes
     * reciben su inventario respetando los boletos ya emitidos y el contador de libres.
     */
    public function up(): void
    {
        Schema::create('vagones', function (Blueprint $table) {
            $table->id('id_vagon');
            $table->foreignId('id_viaje')
                ->constrained('viajes', 'id_viaje')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->unsignedSmallInteger('capacidad');
            $table->timestamps();

            $table->unique(['id_viaje', 'numero']);
        });

        Schema::create('inventario_asientos', function (Blueprint $table) {
            $table->id('id_asiento');
            $table->foreignId('id_vagon')
                ->constrained('vagones', 'id_vagon')
                ->cascadeOnDelete();
            $table->foreignId('id_viaje')
                ->constrained('viajes', 'id_viaje')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->string('estado', 15)->default('Libre'); // Libre, Reservado, Vendido
            $table->foreignId('id_boleto')
                ->nullable()
                ->unique()
                ->constrained('boletos', 'id_boleto')
                ->nullOnDelete();
            $table->timestamps();

            $table->unique(['id_vagon', 'numero']);
            $table->index(['id_viaje', 'estado']);
        });

        $this->generarInventarioExistente();
    }

    /**
     * Revierte las migraciones.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventario_asientos');
        Schema::dropIfExists('vagones');
    }

    /**
     * Crea el inventario de los viajes registrados antes de existir estas tablas.
     */
    protected function generarInventarioExistente(): void
    {
        $porVagon = (int) config('ferrocarril.asientos_por_vagon');
        $ahora = now();

        foreach (DB::table('viajes')->get(['id_viaje', 'capacidad_total', 'asientos_disponibles']) as $viaje) {
            $boletos = DB::table('boletos')
                ->join('reservas', 'reservas.id_reserva', '=', 'boletos.id_reserva')
                ->where('reservas.id_viaje', $viaje->id_viaje)
                ->whereIn('boletos.estado_boleto', ['Pendiente', 'Emitido', 'Usado'])
                ->orderBy('boletos.id_boleto')
                ->get(['boletos.id_boleto', 'boletos.estado_boleto']);

            // Lo que el contador daba por ocupado sin boleto queda reservado.
            $bloqueados = max(0, $viaje->capacidad_total - $viaje->asientos_disponibles - $boletos->count());
            $total = max((int) $viaje->capacidad_total, $boletos->count() + $bloqueados);
            $asiento = 0;
            $libres = 0;

            for ($numeroVagon = 1; $asiento < $total; $numeroVagon++) {
                $capacidad = min($porVagon, $total - $asiento);
                $idVagon = DB::table('vagones')->insertGetId([
                    'id_viaje' => $viaje->id_viaje,
                    'numero' => $numeroVagon,
                    'capacidad' => $capacidad,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ], 'id_vagon');

                $filas = [];

                for ($numero = 1; $numero <= $capacidad; $numero++, $asiento++) {
                    $boleto = $boletos->get($asiento);
                    $estado = match (true) {
                        $boleto !== null => $boleto->estado_boleto === 'Pendiente' ? 'Reservado' : 'Vendido',
                        $asiento < $boletos->count() + $bloqueados => 'Reservado',
                        default => 'Libre',
                    };
                    $libres += $estado === 'Libre' ? 1 : 0;

                    $filas[] = [
                        'id_vagon' => $idVagon,
                        'id_viaje' => $viaje->id_viaje,
                        'numero' => $numero,
                        'estado' => $estado,
                        'id_boleto' => $boleto?->id_boleto,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                }

                DB::table('inventario_asientos')->insert($filas);
            }

            DB::table('viajes')->where('id_viaje', $viaje->id_viaje)->update([
                'capacidad_total' => $total,
                'asientos_disponibles' => $libres,
            ]);
        }
    }
};
