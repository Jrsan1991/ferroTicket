<?php

namespace Database\Factories;

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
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
            'id_usuario' => null,
            'nombre_emprendimiento' => fake()->company(),
            'categoria' => fake()->randomElement(['Gastronomía', 'Artesanía', 'Hospedaje', 'Turismo comunitario', 'Naturaleza']),
            'descripcion' => fake()->paragraph(),
            'acreditado_oficial' => false,
        ];
    }

    /**
     * Indicate that the attraction is officially accredited.
     */
    public function acreditado(): static
    {
        return $this->state(fn (array $attributes) => [
            'acreditado_oficial' => true,
        ]);
    }

    /**
     * Indicate that the venture is managed by a registered user.
     */
    public function conResponsable(): static
    {
        return $this->state(fn (array $attributes) => [
            'id_usuario' => Usuario::factory(),
        ]);
    }
}
