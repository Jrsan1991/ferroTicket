<?php

namespace Database\Seeders;

use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use Illuminate\Database\Seeder;

class RutaSeeder extends Seeder
{
    /**
     * Registra la ruta inicial Ibarra–Salinas del Tren de la Libertad.
     *
     * No toca una ruta Ibarra–Salinas ya registrada; las paradas intermedias
     * las agrega la administración desde la aplicación.
     */
    public function run(): void
    {
        [$ibarra, $salinas] = array_map(
            fn (string $nombre): Estacion => Estacion::buscarPorNombre($nombre) ?? Estacion::create(['nombre' => $nombre]),
            ['Ibarra', 'Salinas'],
        );

        $ruta = RutaFerroviaria::where('estacion_origen', $ibarra->nombre)
            ->where('estacion_destino', $salinas->nombre)
            ->first()
            ?? RutaFerroviaria::firstOrCreate(
                ['codigo_ruta' => 'IBR-SAL'],
                [
                    'nombre' => 'Tren de la Libertad Ibarra - Salinas',
                    'estacion_origen' => $ibarra->nombre,
                    'estacion_destino' => $salinas->nombre,
                    'distancia_km' => 30.1,
                    'estado_ruta' => 'Activa',
                ],
            );

        if (! $ruta->paradas()->exists()) {
            $ruta->definirParadas([$ibarra->id_estacion, $salinas->id_estacion]);
        }
    }
}
