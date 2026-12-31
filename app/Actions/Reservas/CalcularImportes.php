<?php

namespace App\Actions\Reservas;

use App\Models\Tarifa;
use App\Models\Viaje;
use Illuminate\Validation\ValidationException;

/**
 * Calcula lo que cuesta una orden: precio de cada pasajero, descuentos, impuesto y total.
 *
 * Todo se opera en centavos. El impuesto se aplica sobre el importe ya descontado.
 */
class CalcularImportes
{
    /**
     * @param  array<int, string>  $tipos  Categoría de cada pasajero, en el orden del formulario.
     * @return array{
     *     lineas: array<int, array{tipo_pasajero: string, id_tarifa: int, precio_base: string, porcentaje: string, precio: string}>,
     *     subtotal: string,
     *     total_descuento: string,
     *     porcentaje_impuesto: string,
     *     monto_impuesto: string,
     *     monto_total: string
     * }
     *
     * @throws ValidationException
     */
    public function __invoke(Viaje $viaje, array $tipos): array
    {
        $cotizaciones = Tarifa::cotizarCategorias($viaje->id_ruta, $viaje->fecha_hora_salida);
        $subtotal = 0;
        $pagado = 0;
        $lineas = [];

        foreach ($tipos as $indice => $tipo) {
            $cotizacion = $cotizaciones[$tipo] ?? throw ValidationException::withMessages([
                "pasajeros.{$indice}.tipo_pasajero" => "No existe una tarifa vigente para el tipo de pasajero {$tipo}.",
            ]);

            $subtotal += Tarifa::aCentesimas($cotizacion['precio_base']);
            $pagado += $cotizacion['centavos'];

            $lineas[] = [
                'tipo_pasajero' => $tipo,
                'id_tarifa' => $cotizacion['tarifa']->id_tarifa,
                'precio_base' => $cotizacion['precio_base'],
                'porcentaje' => $cotizacion['porcentaje'],
                'precio' => $cotizacion['precio'],
            ];
        }

        $porcentajeImpuesto = Tarifa::aCentesimas(number_format((float) config('ferrocarril.porcentaje_iva'), 2, '.', ''));
        $impuesto = intdiv($pagado * $porcentajeImpuesto + 5000, 10000);

        return [
            'lineas' => $lineas,
            'subtotal' => Tarifa::desdeCentesimas($subtotal),
            'total_descuento' => Tarifa::desdeCentesimas($subtotal - $pagado),
            'porcentaje_impuesto' => Tarifa::desdeCentesimas($porcentajeImpuesto),
            'monto_impuesto' => Tarifa::desdeCentesimas($impuesto),
            'monto_total' => Tarifa::desdeCentesimas($pagado + $impuesto),
        ];
    }
}
