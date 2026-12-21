<?php

namespace Database\Factories;

use App\Models\RutaFerroviaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RutaFerroviaria>
 */
class RutaFerroviariaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $origen = fake()->city();
        $destino = fake()->city();

        return [
            'codigo_ruta' => fake()->unique()->bothify('RT-###??'),
            'nombre' => "{$origen} - {$destino}",
            'estacion_origen' => $origen,
            'estacion_destino' => $destino,
            'paradas_intermedias' => null,
            'distancia_km' => fake()->randomFloat(2, 5, 300),
            'estado_ruta' => 'Activa',
        ];
    }

    /**
     * Indica que la ruta está inactiva.
     */
    public function inactiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_ruta' => 'Inactiva',
        ]);
    }
}
