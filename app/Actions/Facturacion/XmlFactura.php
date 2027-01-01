<?php

namespace App\Actions\Facturacion;

use App\Models\FacturaElectronica;
use App\Models\Reserva;
use App\Models\Tarifa;
use DOMDocument;
use DOMElement;

/**
 * Arma el XML de la factura según el formato 1.1.0 del SRI.
 *
 * Todo se calcula en centavos y el impuesto de las líneas suma exactamente el de la orden.
 */
class XmlFactura
{
    /**
     * Códigos del SRI para cada porcentaje de IVA.
     */
    protected const CODIGOS_IVA = [0 => '0', 5 => '5', 12 => '2', 13 => '10', 14 => '3', 15 => '4'];

    /**
     * Forma de pago del SRI para cada método de pago propio.
     */
    protected const FORMAS_DE_PAGO = ['Efectivo' => '01', 'Tarjeta' => '19', 'Transferencia' => '20'];

    protected const TIPOS_IDENTIFICACION = ['Ruc' => '04', 'Cedula' => '05', 'Pasaporte' => '06', 'ConsumidorFinal' => '07'];

    /**
     * Las líneas tal como quedaron en el comprobante emitido, en centavos.
     *
     * @return list<array{descripcion: string, base: int, neto: int}>
     */
    public function lineasDelComprobante(string $xml): array
    {
        $documento = new DOMDocument;
        $documento->loadXML($xml);
        $lineas = [];

        foreach ($documento->getElementsByTagName('detalle') as $detalle) {
            $valor = fn (string $campo): string => $detalle->getElementsByTagName($campo)->item(0)->textContent ?? '';

            $lineas[] = [
                'descripcion' => $valor('descripcion'),
                'base' => Tarifa::aCentesimas($valor('precioUnitario')),
                'neto' => Tarifa::aCentesimas($valor('precioTotalSinImpuesto')),
            ];
        }

        return $lineas;
    }

    public function __invoke(FacturaElectronica $factura, Reserva $reserva): string
    {
        $reserva->loadMissing(['boletos.tarifa', 'boletos.pasajero', 'viaje.ruta', 'pagos']);
        $zona = config('ferrocarril.zona_horaria');
        $emisor = config('facturacion.emisor');
        $lineas = $this->lineas($reserva);

        $documento = new DOMDocument('1.0', 'UTF-8');
        $documento->formatOutput = true;
        $raiz = $documento->createElement('factura');
        $raiz->setAttribute('id', 'comprobante');
        $raiz->setAttribute('version', '1.1.0');
        $documento->appendChild($raiz);

        $this->agregar($raiz, 'infoTributaria', [
            'ambiente' => $factura->ambiente,
            'tipoEmision' => '1',
            'razonSocial' => $emisor['razon_social'],
            'nombreComercial' => $emisor['nombre_comercial'],
            'ruc' => $emisor['ruc'],
            'claveAcceso' => $factura->clave_acceso,
            'codDoc' => '01',
            'estab' => $factura->establecimiento,
            'ptoEmi' => $factura->punto_emision,
            'secuencial' => sprintf('%09d', $factura->secuencial),
            'dirMatriz' => $emisor['direccion'],
        ]);

        $codigoIva = self::CODIGOS_IVA[(int) $factura->porcentaje_impuesto] ?? '0';
        $informacion = $this->agregar($raiz, 'infoFactura', array_filter([
            'fechaEmision' => $factura->fecha_emision->setTimezone($zona)->format('d/m/Y'),
            'dirEstablecimiento' => $emisor['direccion'],
            'obligadoContabilidad' => $emisor['obligado_contabilidad'],
            'tipoIdentificacionComprador' => self::TIPOS_IDENTIFICACION[$factura->tipo_identificacion] ?? '07',
            'razonSocialComprador' => $factura->razon_social,
            'identificacionComprador' => $factura->identificacion,
            'direccionComprador' => $factura->direccion,
            'totalSinImpuestos' => $factura->total_sin_impuestos,
            'totalDescuento' => $factura->total_descuento,
        ], fn (?string $valor): bool => $valor !== null && $valor !== ''));

        $totales = $this->agregar($informacion, 'totalConImpuestos');
        $this->agregar($totales, 'totalImpuesto', [
            'codigo' => '2',
            'codigoPorcentaje' => $codigoIva,
            'baseImponible' => $factura->total_sin_impuestos,
            'valor' => $factura->monto_impuesto,
        ]);
        $this->agregar($informacion, 'propina', texto: '0.00');
        $this->agregar($informacion, 'importeTotal', texto: $factura->importe_total);
        $this->agregar($informacion, 'moneda', texto: 'DOLAR');

        $pagos = $this->agregar($informacion, 'pagos');

        foreach ($this->pagos($reserva) as $forma => $centavos) {
            $this->agregar($pagos, 'pago', ['formaPago' => (string) $forma, 'total' => Tarifa::desdeCentesimas($centavos)]);
        }

        $detalles = $this->agregar($raiz, 'detalles');

        foreach ($lineas as $linea) {
            $detalle = $this->agregar($detalles, 'detalle', [
                'codigoPrincipal' => $linea['codigo'],
                'descripcion' => $linea['descripcion'],
                'cantidad' => '1',
                'precioUnitario' => Tarifa::desdeCentesimas($linea['base']),
                'descuento' => Tarifa::desdeCentesimas($linea['base'] - $linea['neto']),
                'precioTotalSinImpuesto' => Tarifa::desdeCentesimas($linea['neto']),
            ]);

            $this->agregar($this->agregar($detalle, 'impuestos'), 'impuesto', [
                'codigo' => '2',
                'codigoPorcentaje' => $codigoIva,
                'tarifa' => (string) (int) $factura->porcentaje_impuesto,
                'baseImponible' => Tarifa::desdeCentesimas($linea['neto']),
                'valor' => Tarifa::desdeCentesimas($linea['impuesto']),
            ]);
        }

        return (string) $documento->saveXML();
    }

    /**
     * Una línea por boleto vendido, con sus importes en centavos.
     *
     * @return list<array{codigo: string, descripcion: string, base: int, neto: int, impuesto: int}>
     */
    public function lineas(Reserva $reserva): array
    {
        $salida = $reserva->viaje->fecha_hora_salida->setTimezone(config('ferrocarril.zona_horaria'))->format('d/m/Y');
        $porcentaje = Tarifa::aCentesimas($reserva->porcentaje_impuesto);
        $pendiente = Tarifa::aCentesimas($reserva->monto_impuesto);
        $boletos = $reserva->boletos->whereNotIn('estado_boleto', ['Anulado'])->sortBy('id_boleto')->values();
        $lineas = [];

        foreach ($boletos as $indice => $boleto) {
            $neto = Tarifa::aCentesimas($boleto->precio);
            $impuesto = $indice === $boletos->count() - 1 ? $pendiente : intdiv($neto * $porcentaje + 5000, 10000);
            $pendiente -= $impuesto;

            $categoria = Tarifa::etiquetaTipo($boleto->pasajero->tipo_pasajero);

            $lineas[] = [
                'codigo' => "PASAJE-{$boleto->id_tarifa}",
                // La categoría es la del pasajero: su tarifa puede ser la de adulto con descuento.
                'descripcion' => "Pasaje {$reserva->viaje->ruta->nombre}, {$salida}, {$categoria}",
                'base' => max($neto, Tarifa::aCentesimas($boleto->tarifa->precio ?? $boleto->precio)),
                'neto' => $neto,
                'impuesto' => $impuesto,
            ];
        }

        return $lineas;
    }

    /**
     * Lo cobrado, sumado por forma de pago del SRI, en centavos. PHP vuelve enteras las
     * claves como '20', por eso quien las escribe las convierte a texto.
     *
     * @return array<int|string, int>
     */
    protected function pagos(Reserva $reserva): array
    {
        $porForma = [];

        foreach ($reserva->pagos->where('estado_pago', 'Aprobado') as $pago) {
            $forma = self::FORMAS_DE_PAGO[$pago->metodo_pago] ?? '20';
            $porForma[$forma] = ($porForma[$forma] ?? 0) + Tarifa::aCentesimas($pago->monto);
        }

        return $porForma === [] ? ['20' => Tarifa::aCentesimas($reserva->monto_total)] : $porForma;
    }

    /**
     * Añade un elemento, con texto o con hijos simples. El texto se escapa siempre.
     *
     * @param  array<string, string|null>  $hijos
     */
    protected function agregar(DOMElement $padre, string $nombre, array $hijos = [], ?string $texto = null): DOMElement
    {
        $documento = $padre->ownerDocument;
        assert($documento !== null);

        $elemento = $documento->createElement($nombre);
        $padre->appendChild($elemento);

        if ($texto !== null) {
            $elemento->appendChild($documento->createTextNode($texto));
        }

        foreach ($hijos as $hijo => $valor) {
            $this->agregar($elemento, $hijo, texto: (string) $valor);
        }

        return $elemento;
    }
}
