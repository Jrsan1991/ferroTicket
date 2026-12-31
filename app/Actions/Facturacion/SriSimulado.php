<?php

namespace App\Actions\Facturacion;

use App\Exceptions\SriNoDisponible;
use App\Models\FacturaElectronica;
use DOMDocument;

/**
 * Autoriza comprobantes localmente, para desarrollo y pruebas. No envía nada al SRI y lo
 * que autoriza no tiene validez tributaria. No funciona en producción.
 */
class SriSimulado implements ServicioSri
{
    public static function disponible(): bool
    {
        return config('facturacion.servicio') === 'simulado' && ! app()->isProduction();
    }

    public function autorizar(FacturaElectronica $factura): array
    {
        if (! self::disponible()) {
            throw new SriNoDisponible('Todavía no hay un servicio del SRI configurado.');
        }

        $mensaje = $this->errorDeRecepcion($factura);

        return [
            'autorizada' => $mensaje === null,
            'numero' => $mensaje === null ? $factura->clave_acceso : null,
            'mensaje' => $mensaje,
            'simulada' => true,
        ];
    }

    /**
     * Las comprobaciones básicas que hace la recepción del SRI.
     */
    protected function errorDeRecepcion(FacturaElectronica $factura): ?string
    {
        $clave = $factura->clave_acceso;

        if (preg_match('/^\d{49}$/', $clave) !== 1 || (int) $clave[48] !== ClaveAcceso::digitoVerificador(substr($clave, 0, 48))) {
            return 'La clave de acceso no es válida.';
        }

        $documento = new DOMDocument;

        if (! @$documento->loadXML($factura->xml)) {
            return 'El archivo XML no está bien formado.';
        }

        if ($documento->getElementsByTagName('claveAcceso')->item(0)?->textContent !== $clave) {
            return 'La clave de acceso del XML no coincide.';
        }

        return null;
    }
}
