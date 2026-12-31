<?php

namespace Database\Factories;

use App\Models\Frecuencia;
use App\Models\RutaFerroviaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Frecuencia>
 */
class FrecuenciaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_ruta' => RutaFerroviaria::factory(),
            'convoy' => 'Convoy '.fake()->unique()->numberBetween(1000, 9999),
            'hora_salida' => '09:00',
            'duracion_minutos' => 120,
            'dias_semana' => [1, 2, 3, 4, 5, 6, 7],
            'fecha_inicio' => now()->addDay()->toDateString(),
            'fecha_fin' => now()->addDays(7)->toDateString(),
            'capacidad_total' => 40,
            'precio_base' => 10,
        ];
    }
}
