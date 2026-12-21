<?php

namespace Database\Factories;

use App\Models\Boleto;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ValidacionAbordaje>
 */
class ValidacionAbordajeFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_boleto' => Boleto::factory(),
            'id_usuario' => Usuario::factory(),
            'estacion' => fake()->city(),
            'resultado' => 'Aprobado',
            'observacion' => null,
            'fecha_hora_validacion' => now(),
        ];
    }
}
