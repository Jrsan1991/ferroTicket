<?php

namespace App\Actions\Boletos;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Dibuja códigos QR en negro sobre blanco, con su margen de silencio, para pantalla y papel.
 */
class CodigoQr
{
    /**
     * Módulos en blanco alrededor del código, los que exige la norma para leerlo bien.
     */
    public const MARGEN = 4;

    /**
     * @return list<list<bool>> Filas de módulos; true donde va un cuadro negro.
     */
    public static function matriz(string $contenido): array
    {
        $matriz = Encoder::encode($contenido, ErrorCorrectionLevel::M())->getMatrix();
        $filas = [];

        for ($y = 0; $y < $matriz->getHeight(); $y++) {
            $fila = [];

            for ($x = 0; $x < $matriz->getWidth(); $x++) {
                $fila[] = $matriz->get($x, $y) === 1;
            }

            $filas[] = $fila;
        }

        return $filas;
    }

    /**
     * Imagen SVG autocontenida, sin referencias externas.
     */
    public static function svg(string $contenido): string
    {
        $matriz = self::matriz($contenido);
        $lado = count($matriz) + 2 * self::MARGEN;
        $trazo = '';

        foreach ($matriz as $y => $fila) {
            foreach ($fila as $x => $oscuro) {
                if ($oscuro) {
                    $trazo .= 'M'.($x + self::MARGEN).' '.($y + self::MARGEN).'h1v1h-1z';
                }
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$lado.' '.$lado.'" shape-rendering="crispEdges">'
            .'<rect width="100%" height="100%" fill="#fff"/>'
            .'<path fill="#000" d="'.$trazo.'"/>'
            .'</svg>';
    }
}
