<?php

namespace Database\Factories;

use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Notificacion>
 */
class NotificacionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_usuario' => Usuario::factory(),
            'titulo' => fake()->sentence(4),
            'mensaje' => fake()->paragraph(),
            'tipo' => 'General',
            'canal' => 'Sistema',
            'leida' => false,
            'fecha_lectura' => null,
        ];
    }

    /**
     * Indicate that the notification has been read.
     */
    public function leida(): static
    {
        return $this->state(fn (array $attributes) => [
            'leida' => true,
            'fecha_lectura' => now(),
        ]);
    }
}
