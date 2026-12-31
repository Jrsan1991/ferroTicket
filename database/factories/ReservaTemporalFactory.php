<?php

namespace Database\Factories;

use App\Models\InventarioAsiento;
use App\Models\ReservaTemporal;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReservaTemporal>
 */
class ReservaTemporalFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'token' => Str::random(40),
            'id_viaje' => Viaje::factory(),
            'id_asiento' => fn (array $attributes) => InventarioAsiento::query()
                ->where('id_viaje', $attributes['id_viaje'])
                ->where('estado', InventarioAsiento::LIBRE)
                ->value('id_asiento'),
            'expira_en' => now()->addMinutes((int) config('ferrocarril.minutos_bloqueo')),
        ];
    }

    /**
     * Indica que la retención ya venció.
     */
    public function vencida(): static
    {
        return $this->state(fn (array $attributes) => [
            'expira_en' => now()->subMinute(),
        ]);
    }
}
