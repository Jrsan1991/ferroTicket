<?php

namespace Database\Factories;

use App\Models\Pasajero;
use App\Models\Reserva;
use App\Rules\DocumentoIdentidad;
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
            'tipo_documento' => 'Cedula',
            'identificacion' => fn () => self::cedula(),
            'fecha_nacimiento' => fake()->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'tipo_pasajero' => 'Adulto',
        ];
    }

    /**
     * Genera una cédula ecuatoriana válida y distinta en cada llamada.
     */
    public static function cedula(): string
    {
        $base = sprintf('%02d%d%06d', fake()->numberBetween(1, 24), fake()->numberBetween(0, 5), fake()->unique()->numberBetween(0, 999999));

        return $base.DocumentoIdentidad::digitoVerificador($base);
    }
}
