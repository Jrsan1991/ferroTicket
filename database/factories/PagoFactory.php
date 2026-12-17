<?php

namespace Database\Factories;

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pago>
 */
class PagoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory(),
            'id_usuario' => Usuario::factory(),
            'monto' => fake()->randomFloat(2, 5, 60),
            'metodo_pago' => 'Efectivo',
            'referencia_transaccion' => null,
            'estado_pago' => 'Aprobado',
            'fecha_pago' => now(),
        ];
    }

    /**
     * Indicate that the payment is awaiting approval.
     */
    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_pago' => 'Pendiente',
            'fecha_pago' => null,
        ]);
    }
}
