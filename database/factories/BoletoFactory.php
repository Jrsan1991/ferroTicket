<?php

namespace Database\Factories;

use App\Models\Boleto;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Tarifa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Boleto>
 */
class BoletoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory()->confirmada(),
            'id_pasajero' => fn (array $attributes) => Pasajero::factory()->create(['id_reserva' => $attributes['id_reserva']])->id_pasajero,
            'id_tarifa' => Tarifa::factory(),
            'codigo_boleto' => Boleto::generarCodigo(),
            'precio' => fake()->randomFloat(2, 5, 60),
            'estado_boleto' => 'Emitido',
            'fecha_emision' => now(),
        ];
    }

    /**
     * Indicate that the ticket is awaiting payment.
     */
    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Pendiente',
            'fecha_emision' => null,
        ]);
    }

    /**
     * Indicate that the ticket has already been used to board.
     */
    public function usado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Usado',
        ]);
    }

    /**
     * Indicate that the ticket has been voided.
     */
    public function anulado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Anulado',
        ]);
    }
}
