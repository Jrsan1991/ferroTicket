<?php

namespace App\Actions\Facturacion;

use App\Models\FacturaElectronica;
use App\Models\Reserva;
use App\Models\Tarifa;
use Illuminate\Support\Facades\DB;

/**
 * Genera la factura de una venta pagada y la deja en la cola de envío al SRI.
 */
class EmitirFactura
{
    public function __construct(
        protected DatosFiscales $datosFiscales,
        protected XmlFactura $xmlFactura,
    ) {}

    /**
     * Cada venta tiene una sola factura: repetir la llamada devuelve la ya emitida.
     */
    public function __invoke(Reserva $reserva): FacturaElectronica
    {
        return DB::transaction(function () use ($reserva): FacturaElectronica {
            $existente = FacturaElectronica::where('id_reserva', $reserva->id_reserva)->first();

            if ($existente !== null) {
                return $existente;
            }

            $reserva->load(['boletos.tarifa', 'boletos.pasajero', 'pasajeros', 'viaje.ruta', 'pagos']);

            $comprador = $reserva->fiscal_tipo_identificacion !== null
                ? [
                    'fiscal_tipo_identificacion' => $reserva->fiscal_tipo_identificacion,
                    'fiscal_identificacion' => $reserva->fiscal_identificacion,
                    'fiscal_razon_social' => $reserva->fiscal_razon_social,
                    'fiscal_direccion' => $reserva->fiscal_direccion,
                ]
                : $this->datosFiscales->atributos($this->datosFiscales->propuestos($reserva));

            $emisor = config('facturacion.emisor');
            $ambiente = (string) config('facturacion.ambiente');
            $secuencial = 1 + (int) FacturaElectronica::query()
                ->where('ambiente', $ambiente)
                ->where('establecimiento', $emisor['establecimiento'])
                ->where('punto_emision', $emisor['punto_emision'])
                ->lockForUpdate()
                ->max('secuencial');
            $fecha = now();

            $factura = new FacturaElectronica([
                'id_reserva' => $reserva->id_reserva,
                'ambiente' => $ambiente,
                'establecimiento' => $emisor['establecimiento'],
                'punto_emision' => $emisor['punto_emision'],
                'secuencial' => $secuencial,
                'clave_acceso' => ClaveAcceso::generar(
                    $fecha->setTimezone(config('ferrocarril.zona_horaria')),
                    '01',
                    $emisor['ruc'],
                    $ambiente,
                    $emisor['establecimiento'].$emisor['punto_emision'],
                    $secuencial,
                    str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                ),
                'tipo_identificacion' => $comprador['fiscal_tipo_identificacion'],
                'identificacion' => $comprador['fiscal_identificacion'],
                'razon_social' => $comprador['fiscal_razon_social'],
                'direccion' => $comprador['fiscal_direccion'],
                'correo' => $reserva->correo_contacto,
                'total_sin_impuestos' => Tarifa::desdeCentesimas(
                    Tarifa::aCentesimas($reserva->subtotal) - Tarifa::aCentesimas($reserva->total_descuento),
                ),
                'total_descuento' => $reserva->total_descuento,
                'porcentaje_impuesto' => $reserva->porcentaje_impuesto,
                'monto_impuesto' => $reserva->monto_impuesto,
                'importe_total' => $reserva->monto_total,
                'proximo_intento_en' => $fecha,
                'fecha_emision' => $fecha,
            ]);
            $factura->xml = ($this->xmlFactura)($factura, $reserva);
            $factura->save();

            return $factura;
        });
    }
}
