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
     * Define el estado predeterminado del modelo.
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
            'estado' => 'Pendiente',
        ];
    }

    /**
     * Indica que el atractivo está autorizado y por tanto publicado.
     */
    public function autorizado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'Autorizado',
        ]);
    }

    /**
     * Indica que el emprendimiento es administrado por un usuario registrado.
     */
    public function conResponsable(): static
    {
        return $this->state(fn (array $attributes) => [
            'id_usuario' => Usuario::factory(),
        ]);
    }
}
