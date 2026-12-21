<?php

namespace Database\Factories;

use App\Models\Pasajero;
use App\Models\Reserva;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pasajero>
 */
class PasajeroFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory(),
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'identificacion' => fake()->unique()->numerify('##########'),
            'fecha_nacimiento' => fake()->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'tipo_pasajero' => 'Adulto',
        ];
    }
}
