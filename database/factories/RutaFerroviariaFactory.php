<?php

namespace Database\Factories;

use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RutaFerroviaria>
 */
class RutaFerroviariaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $origen = fake()->city();
        $destino = fake()->city();

        return [
            'codigo_ruta' => fake()->unique()->bothify('RT-###??'),
            'nombre' => "{$origen} - {$destino}",
            'estacion_origen' => $origen,
            'estacion_destino' => $destino,
            'distancia_km' => fake()->randomFloat(2, 5, 300),
            'estado_ruta' => 'Activa',
        ];
    }

    /**
     * Registra las paradas de la ruta en el orden indicado; sin nombres usa su origen y destino.
     */
    public function conParadas(string ...$nombres): static
    {
        return $this->afterCreating(function (RutaFerroviaria $ruta) use ($nombres): void {
            $ids = collect($nombres ?: [$ruta->estacion_origen, $ruta->estacion_destino])
                ->map(fn (string $nombre): int => (Estacion::buscarPorNombre($nombre) ?? Estacion::create(['nombre' => $nombre]))->id_estacion);

            $ruta->definirParadas($ids->values()->all());
        });
    }

    /**
     * Indica que la ruta está inactiva.
     */
    public function inactiva(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado_ruta' => 'Inactiva',
        ]);
    }
}
