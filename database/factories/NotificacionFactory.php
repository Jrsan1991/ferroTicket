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
     * Define el estado predeterminado del modelo.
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
     * Indica que la notificación ha sido leída.
     */
    public function leida(): static
    {
        return $this->state(fn (array $attributes) => [
            'leida' => true,
            'fecha_lectura' => now(),
        ]);
    }
}
