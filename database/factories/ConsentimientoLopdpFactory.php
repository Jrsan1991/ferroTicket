<?php

namespace Database\Factories;

use App\Models\ConsentimientoLopdp;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsentimientoLopdp>
 */
class ConsentimientoLopdpFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo: la aceptación de la versión vigente.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_usuario' => Usuario::factory()->sinConsentimiento(),
            'version' => config('lopdp.version'),
            'direccion_ip' => fake()->ipv4(),
            'aceptado_en' => now(),
        ];
    }
}
