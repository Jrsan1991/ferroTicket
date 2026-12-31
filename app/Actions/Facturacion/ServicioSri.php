<?php

namespace App\Actions\Facturacion;

use App\Exceptions\SriNoDisponible;
use App\Models\FacturaElectronica;

/**
 * Envío de comprobantes al SRI.
 */
interface ServicioSri
{
    /**
     * Envía el comprobante y pide su autorización.
     *
     * @return array{autorizada: bool, numero: string|null, mensaje: string|null, simulada: bool}
     *
     * @throws SriNoDisponible Cuando conviene reintentarlo más tarde.
     */
    public function autorizar(FacturaElectronica $factura): array;
}
