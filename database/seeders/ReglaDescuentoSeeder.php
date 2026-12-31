<?php

namespace Database\Seeders;

use App\Models\ReglaDescuento;
use Illuminate\Database\Seeder;

class ReglaDescuentoSeeder extends Seeder
{
    /**
     * Registra los descuentos de partida para las categorías con beneficio.
     *
     * No modifica una categoría que ya tenga reglas. Los porcentajes y requisitos
     * deben confirmarse con la normativa vigente y se ajustan desde Tarifas.
     */
    public function run(): void
    {
        $requisitos = [
            'Nino' => 'Cédula de identidad o partida de nacimiento',
            'Tercera edad' => 'Desde los 65 años: cédula de identidad',
            'Discapacidad' => 'Carné o registro de discapacidad',
            'Estudiante' => 'Educación básica o bachillerato: carné estudiantil vigente',
        ];

        foreach ($requisitos as $categoria => $requisito) {
            ReglaDescuento::firstOrCreate(['tipo_pasajero' => $categoria], [
                'porcentaje' => 50,
                'requisito' => $requisito,
                'fecha_inicio_vigencia' => '2026-01-01',
            ]);
        }
    }
}
