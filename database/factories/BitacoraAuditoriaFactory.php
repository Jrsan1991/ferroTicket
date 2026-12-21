<?php

namespace Database\Factories;

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BitacoraAuditoria>
 */
class BitacoraAuditoriaFactory extends Factory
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
            'accion' => 'Crear',
            'entidad' => 'Viaje',
            'id_entidad' => fake()->numberBetween(1, 1000),
            'valores_anteriores' => null,
            'valores_nuevos' => ['estado_viaje' => 'Programado'],
            'direccion_ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
        ];
    }
}
