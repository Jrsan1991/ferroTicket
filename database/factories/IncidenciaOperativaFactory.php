<?php

namespace Database\Factories;

use App\Models\IncidenciaOperativa;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncidenciaOperativa>
 */
class IncidenciaOperativaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_viaje' => Viaje::factory(),
            'id_usuario' => Usuario::factory(),
            'tipo_incidencia' => fake()->randomElement(['Mecanica', 'Seguridad', 'Clima', 'Pasajero', 'Otra']),
            'descripcion' => fake()->paragraph(),
            'nivel_gravedad' => 'Media',
            'estado_incidencia' => 'Abierta',
            'fecha_reporte' => now(),
            'fecha_resolucion' => null,
        ];
    }

    /**
     * Indica que la incidencia ha sido resuelta.
     */
    public function resuelta(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_incidencia' => 'Resuelta',
            'fecha_resolucion' => now(),
        ]);
    }
}
