<?php

namespace Database\Factories;

use App\Models\Reembolso;
use App\Models\Reserva;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reembolso>
 */
class ReembolsoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory()->confirmada(),
            'monto' => 10,
            'motivo' => 'Cancelación de la reserva',
        ];
    }
}
