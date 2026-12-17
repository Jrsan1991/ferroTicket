<?php

namespace Database\Factories;

use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reserva>
 */
class ReservaFactory extends Factory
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
            'id_viaje' => Viaje::factory(),
            'codigo_reserva' => fake()->unique()->bothify('RES-??????????'),
            'cantidad_pasajeros' => 1,
            'monto_total' => fake()->randomFloat(2, 5, 60),
            'estado_reserva' => 'Pendiente',
            'fecha_expiracion' => now()->addMinutes(Reserva::MINUTOS_EXPIRACION),
        ];
    }

    /**
     * Indicate that the reservation has been paid and confirmed.
     */
    public function confirmada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_reserva' => 'Confirmada',
            'fecha_expiracion' => null,
        ]);
    }

    /**
     * Indicate that the reservation has been cancelled.
     */
    public function cancelada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_reserva' => 'Cancelada',
            'fecha_expiracion' => null,
        ]);
    }

    /**
     * Indicate that the pending reservation has passed its expiration time.
     */
    public function expirada(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_expiracion' => now()->subMinute(),
        ]);
    }
}
