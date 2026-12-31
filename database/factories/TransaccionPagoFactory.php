<?php

namespace Database\Factories;

use App\Models\Reserva;
use App\Models\TransaccionPago;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransaccionPago>
 */
class TransaccionPagoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_reserva' => Reserva::factory(),
            'pasarela' => 'simulada',
            'referencia' => TransaccionPago::generarReferencia(),
            'monto' => 10,
            'expira_en' => now()->addMinutes(10),
        ];
    }
}
