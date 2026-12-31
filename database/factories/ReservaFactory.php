<?php

namespace Database\Factories;

use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Reserva>
 */
class ReservaFactory extends Factory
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
            'id_viaje' => Viaje::factory(),
            // En mayúsculas, como los genera Reserva::generarCodigo().
            'codigo_reserva' => Str::upper(fake()->unique()->bothify('RES-??????????')),
            'cantidad_pasajeros' => 1,
            'monto_total' => fake()->randomFloat(2, 5, 60),
            'subtotal' => fn (array $attributes) => $attributes['monto_total'],
            'estado_reserva' => 'Pendiente',
            'fecha_expiracion' => now()->addMinutes(Reserva::MINUTOS_EXPIRACION),
        ];
    }

    /**
     * Indica que la reserva ha sido pagada y confirmada.
     */
    public function confirmada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_reserva' => 'Confirmada',
            'fecha_expiracion' => null,
        ]);
    }

    /**
     * Indica que la reserva ha sido cancelada.
     */
    public function cancelada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_reserva' => 'Cancelada',
            'fecha_expiracion' => null,
        ]);
    }

    /**
     * Indica que la reserva pendiente ha superado su tiempo de expiración.
     */
    public function expirada(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_expiracion' => now()->subMinute(),
        ]);
    }
}
