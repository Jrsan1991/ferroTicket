<?php

namespace Database\Factories;

use App\Models\ReporteProgramado;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReporteProgramado>
 */
class ReporteProgramadoFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_usuario' => Usuario::factory()->conPermisos(['reportes.ver', 'reportes.exportar']),
            'nombre' => 'Ventas del día',
            'frecuencia' => 'diaria',
            'hora' => '07:00',
            'expresion_cron' => ReporteProgramado::expresion('diaria', '07:00', null, null),
            'formato' => 'pdf',
            'destinatarios' => [fake()->safeEmail()],
            'filtros' => ['agrupar' => 'ruta'],
            'activo' => true,
            'proximo_envio_en' => now()->subMinute(),
        ];
    }
}
