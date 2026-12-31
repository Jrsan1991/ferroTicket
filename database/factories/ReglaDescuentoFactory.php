<?php

namespace Database\Factories;

use App\Models\ReglaDescuento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReglaDescuento>
 */
class ReglaDescuentoFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo_pasajero' => 'Nino',
            'porcentaje' => 50,
            'requisito' => 'Cédula de identidad o partida de nacimiento',
            'fecha_inicio_vigencia' => now()->subMonth()->toDateString(),
            'fecha_fin_vigencia' => null,
            'activa' => true,
        ];
    }
}
