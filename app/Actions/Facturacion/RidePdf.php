<?php

namespace App\Actions\Facturacion;

use App\Actions\Documentos\DocumentoPdf;
use App\Models\FacturaElectronica;
use App\Models\Tarifa;

/**
 * RIDE: la representación impresa de una factura electrónica autorizada.
 */
class RidePdf
{
    public function __construct(protected XmlFactura $xmlFactura) {}

    public function __invoke(FacturaElectronica $factura): string
    {
        $factura->loadMissing('reserva');
        $emisor = config('facturacion.emisor');
        $zona = config('ferrocarril.zona_horaria');
        $pdf = new DocumentoPdf;

        $pdf->texto(40, 55, $emisor['razon_social'], 14, true);
        $pdf->texto(40, 72, "RUC: {$emisor['ruc']}", 10);
        $pdf->texto(40, 86, $emisor['direccion'], 10);
        $pdf->texto(40, 100, "Obligado a llevar contabilidad: {$emisor['obligado_contabilidad']}", 10);

        $pdf->texto(350, 55, 'FACTURA', 16, true);
        $pdf->texto(350, 72, "No. {$factura->numero()}", 11);
        $pdf->texto(350, 86, 'Ambiente: '.($factura->ambiente === '2' ? 'PRODUCCIÓN' : 'PRUEBAS'), 10);
        $pdf->texto(350, 100, 'Autorizada: '.($factura->autorizada_en?->setTimezone($zona)->format('d/m/Y H:i') ?? '-'), 10);

        $pdf->texto(40, 128, 'Número de autorización y clave de acceso', 9, true);
        $pdf->texto(40, 142, $factura->clave_acceso, 11);

        if ($factura->simulada) {
            $pdf->rectangulo(40, 154, 515, 22, [254, 226, 226]);
            $pdf->texto(48, 169, 'DOCUMENTO DE PRUEBA - SIN VALIDEZ TRIBUTARIA', 11, true, [153, 27, 27]);
        }

        $pdf->rectangulo(40, 190, 515, 1, [180, 180, 180]);
        $pdf->texto(40, 208, "Cliente: {$factura->razon_social}", 10);
        $pdf->texto(40, 222, "Identificación: {$factura->identificacion}", 10);
        $pdf->texto(350, 208, 'Fecha de emisión: '.$factura->fecha_emision->setTimezone($zona)->format('d/m/Y'), 10);
        $pdf->texto(350, 222, "Orden: {$factura->reserva->codigo_reserva}", 10);

        if ($factura->direccion !== null) {
            $pdf->texto(40, 236, "Dirección: {$factura->direccion}", 10);
        }

        $y = 262;
        $y = $this->encabezado($pdf, $y);

        // Las líneas salen del XML firmado: anular o reprogramar después no cambia lo facturado.
        foreach ($this->xmlFactura->lineasDelComprobante($factura->xml) as $linea) {
            if ($y > 720) {
                $pdf->nuevaPagina();
                $y = $this->encabezado($pdf, 55);
            }

            // La descripción ocupa los renglones que necesite: recortarla escondía la categoría.
            $renglones = explode("\n", wordwrap($linea['descripcion'], 66));

            foreach ($renglones as $indice => $renglon) {
                $pdf->texto(46, $y + $indice * 11, $renglon, 9);
            }

            $pdf->textoDerecha(410, $y, Tarifa::desdeCentesimas($linea['base']), 9);
            $pdf->textoDerecha(478, $y, Tarifa::desdeCentesimas($linea['base'] - $linea['neto']), 9);
            $pdf->textoDerecha(549, $y, Tarifa::desdeCentesimas($linea['neto']), 9);
            $y += 16 + (count($renglones) - 1) * 11;
        }

        $pdf->rectangulo(40, $y - 6, 515, 1, [180, 180, 180]);
        $y += 14;

        foreach ([
            'Subtotal sin impuestos' => $factura->total_sin_impuestos,
            'Descuento' => $factura->total_descuento,
            "IVA {$factura->porcentaje_impuesto} %" => $factura->monto_impuesto,
            'VALOR TOTAL' => $factura->importe_total,
        ] as $etiqueta => $valor) {
            $total = $etiqueta === 'VALOR TOTAL';
            $pdf->texto(360, $y, $etiqueta, $total ? 11 : 10, $total);
            $pdf->textoDerecha(549, $y, "USD {$valor}", $total ? 11 : 10, $total);
            $y += 17;
        }

        return $pdf->salida();
    }

    protected function encabezado(DocumentoPdf $pdf, float $y): float
    {
        $pdf->rectangulo(40, $y - 13, 515, 19, [238, 238, 238]);
        $pdf->texto(46, $y, 'Descripción', 9, true);
        $pdf->textoDerecha(410, $y, 'P. unitario', 9, true);
        $pdf->textoDerecha(478, $y, 'Descuento', 9, true);
        $pdf->textoDerecha(549, $y, 'Total', 9, true);

        return $y + 22;
    }
}
