<?php

namespace Database\Factories;

use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tarifa>
 */
class TarifaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_ruta' => RutaFerroviaria::factory(),
            'tipo_pasajero' => 'Adulto',
            'precio' => fake()->randomFloat(2, 5, 60),
            'fecha_inicio_vigencia' => now()->subMonth()->toDateString(),
            'fecha_fin_vigencia' => null,
            'activa' => true,
        ];
    }

    /**
     * Indica que la tarifa aplica al tipo de pasajero indicado.
     */
    public function paraTipo(string $tipoPasajero): static
    {
        return $this->state(fn (array $attributes) => [
            'tipo_pasajero' => $tipoPasajero,
        ]);
    }

    /**
     * Indica que la tarifa está inactiva.
     */
    public function inactiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'activa' => false,
        ]);
    }

    /**
     * Indica que la vigencia de la tarifa ya ha finalizado.
     */
    public function vencida(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_inicio_vigencia' => now()->subYear()->toDateString(),
            'fecha_fin_vigencia' => now()->subMonths(2)->toDateString(),
        ]);
    }
}
