<?php

namespace Database\Factories;

use App\Models\RutaFerroviaria;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Viaje>
 */
class ViajeFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $salida = fake()->dateTimeBetween('+1 day', '+1 month');
        $capacidad = fake()->numberBetween(40, 200);

        return [
            'id_ruta' => RutaFerroviaria::factory(),
            // Un convoy distinto por viaje evita cruces de horario fortuitos entre registros de prueba.
            'convoy' => 'Convoy '.fake()->unique()->numberBetween(100, 999999),
            'fecha_hora_salida' => $salida,
            'fecha_hora_llegada' => (clone $salida)->modify('+2 hours'),
            'capacidad_total' => $capacidad,
            'asientos_disponibles' => $capacidad,
            'precio_base' => fake()->randomFloat(2, 1, 50),
            'estado_viaje' => 'Programado',
        ];
    }

    /**
     * Indica que el viaje ha sido cancelado.
     */
    public function cancelado(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_viaje' => 'Cancelado',
        ]);
    }
}
