<?php

namespace App\Actions\Reportes;

use stdClass;

/**
 * El reporte en el JSON de intercambio descrito por public/esquemas/reporte-v1.schema.json,
 * con una huella que permite comprobar que llegó completo y sin cambios.
 */
class ReporteJson
{
    public const VERSION = '1.0';

    public const ESQUEMA = 'esquemas/reporte-v1.schema.json';

    private const CODIFICACION = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR;

    /**
     * @param  array<string, mixed>  $reporte
     */
    public function __invoke(array $reporte, string $generadoPor): string
    {
        $documento = [
            '$schema' => url(self::ESQUEMA),
            'version_esquema' => self::VERSION,
            'sistema' => config('app.name'),
            'emisor' => [
                'ruc' => (string) config('facturacion.emisor.ruc'),
                'razon_social' => (string) config('facturacion.emisor.razon_social'),
            ],
            'generado_por' => $generadoPor,
            'reporte' => $reporte,
        ];
        $documento['integridad'] = ['algoritmo' => 'sha256', 'huella' => self::huella($documento)];

        return json_encode($documento, self::CODIFICACION | JSON_PRETTY_PRINT);
    }

    /**
     * Huella del documento sin su sección de integridad.
     *
     * @param  array<string, mixed>|stdClass  $documento
     */
    public static function huella(array|stdClass $documento): string
    {
        return hash('sha256', json_encode($documento, self::CODIFICACION));
    }
}
