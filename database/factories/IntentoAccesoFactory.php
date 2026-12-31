<?php

namespace Database\Factories;

use App\Models\IntentoAcceso;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IntentoAcceso>
 */
class IntentoAccesoFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo: un intento fallido.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'direccion_ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'exitoso' => false,
            'motivo' => 'Credenciales incorrectas',
        ];
    }
}
