<?php

namespace Database\Factories;

use App\Models\Estacion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Estacion>
 */
class EstacionFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Estación '.fake()->unique()->city(),
            'referencia' => fake()->optional()->streetName(),
            'estado' => 'Activa',
        ];
    }

    /**
     * Indica que la estación está inactiva.
     */
    public function inactiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'Inactiva',
        ]);
    }
}
