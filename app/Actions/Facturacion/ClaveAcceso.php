<?php

namespace App\Actions\Facturacion;

use Carbon\CarbonInterface;

/**
 * La clave de acceso de 49 dígitos que identifica un comprobante electrónico ante el SRI.
 */
class ClaveAcceso
{
    /**
     * @param  string  $tipoComprobante  "01" para facturas.
     * @param  string  $serie  Establecimiento y punto de emisión, seis dígitos.
     * @param  string  $codigoNumerico  Ocho dígitos a elección del emisor.
     */
    public static function generar(
        CarbonInterface $fecha,
        string $tipoComprobante,
        string $ruc,
        string $ambiente,
        string $serie,
        int $secuencial,
        string $codigoNumerico,
    ): string {
        $base = $fecha->format('dmY')
            .$tipoComprobante
            .$ruc
            .$ambiente
            .$serie
            .str_pad((string) $secuencial, 9, '0', STR_PAD_LEFT)
            .$codigoNumerico
            .'1'; // Tipo de emisión normal

        return $base.self::digitoVerificador($base);
    }

    /**
     * Módulo 11 con factores del 2 al 7, de derecha a izquierda.
     */
    public static function digitoVerificador(string $base): int
    {
        $suma = 0;
        $factor = 2;

        for ($i = strlen($base) - 1; $i >= 0; $i--) {
            $suma += (int) $base[$i] * $factor;
            $factor = $factor === 7 ? 2 : $factor + 1;
        }

        $verificador = 11 - $suma % 11;

        return match ($verificador) {
            11 => 0,
            10 => 1,
            default => $verificador,
        };
    }
}
