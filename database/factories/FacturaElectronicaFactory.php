<?php

namespace Database\Factories;

use App\Actions\Facturacion\ClaveAcceso;
use App\Models\FacturaElectronica;
use App\Models\Reserva;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacturaElectronica>
 */
class FacturaElectronicaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $secuencial = fake()->unique()->numberBetween(1, 999999);

        return [
            'id_reserva' => Reserva::factory()->confirmada(),
            'ambiente' => '1',
            'establecimiento' => '001',
            'punto_emision' => '001',
            'secuencial' => $secuencial,
            'clave_acceso' => ClaveAcceso::generar(now(), '01', '0000000000001', '1', '001001', $secuencial, '12345678'),
            'tipo_identificacion' => 'ConsumidorFinal',
            'identificacion' => '9999999999999',
            'razon_social' => 'CONSUMIDOR FINAL',
            'total_sin_impuestos' => 10,
            'total_descuento' => 0,
            'porcentaje_impuesto' => 0,
            'monto_impuesto' => 0,
            'importe_total' => 10,
            'proximo_intento_en' => now(),
            'xml' => '<factura/>',
            'fecha_emision' => now(),
        ];
    }

    public function autorizada(): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => FacturaElectronica::AUTORIZADA,
            'numero_autorizacion' => $atributos['clave_acceso'],
            'autorizada_en' => now(),
            'proximo_intento_en' => null,
        ]);
    }
}
