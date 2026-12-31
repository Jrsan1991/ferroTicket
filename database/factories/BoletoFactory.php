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
     * Ocupa un asiento del viaje con cada boleto vigente o usado, mientras queden libres.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Boleto $boleto): void {
            if ($boleto->estado_boleto === 'Anulado') {
                return;
            }

            $viaje = $boleto->reserva()->firstOrFail()->viaje()->firstOrFail();

            if ($viaje->asientos_disponibles > 0) {
                $viaje->asignarAsientos([$boleto]);
            }
        });
    }

    /**
     * Define el estado predeterminado del modelo.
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
     * Indica que el boleto está pendiente de pago.
     */
    public function pendiente(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Pendiente',
            'fecha_emision' => null,
        ]);
    }

    /**
     * Indica que el boleto ya fue utilizado para abordar.
     */
    public function usado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Usado',
        ]);
    }

    /**
     * Indica que el boleto ha sido anulado.
     */
    public function anulado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_boleto' => 'Anulado',
        ]);
    }
}
