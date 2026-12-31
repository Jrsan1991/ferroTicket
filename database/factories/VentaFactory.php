<?php

namespace Database\Factories;

use App\Models\Reserva;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venta>
 */
class VentaFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory()->confirmada(),
            'canal' => 'Web',
            'metodo_pago' => 'Efectivo',
            'monto' => fake()->randomFloat(2, 5, 60),
            'fecha_venta' => now(),
        ];
    }
}
