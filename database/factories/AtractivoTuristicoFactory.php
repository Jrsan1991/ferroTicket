<?php

namespace Database\Factories;

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AtractivoTuristico>
 */
class AtractivoTuristicoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_ruta' => RutaFerroviaria::factory(),
            'nombre' => fake()->words(3, true),
            'descripcion' => fake()->sentence(),
            'ubicacion' => fake()->city(),
            'tipo_atractivo' => fake()->randomElement(['Natural', 'Cultural', 'Histórico', 'Gastronómico']),
            'estado' => 'Activo',
        ];
    }

    /**
     * Indicate that the attraction is inactive.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'Inactivo',
        ]);
    }
}
