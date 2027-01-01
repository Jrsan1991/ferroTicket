<?php

namespace Database\Factories;

use App\Models\AlertaSeguridad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AlertaSeguridad>
 */
class AlertaSeguridadFactory extends Factory
{
    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ip = fake()->ipv4();

        return [
            'regla' => 'fuerza_bruta',
            'severidad' => 'Alta',
            'estado' => AlertaSeguridad::NUEVA,
            'titulo' => 'Posible ataque de fuerza bruta',
            'descripcion' => "Accesos fallidos repetidos desde {$ip}.",
            'clave' => "ip:{$ip}",
            'direccion_ip' => $ip,
            'ocurrencias' => 5,
            'detectada_en' => now(),
            'ultima_deteccion_en' => now(),
        ];
    }
}
