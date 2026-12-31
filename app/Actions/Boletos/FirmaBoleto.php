<?php

namespace App\Actions\Boletos;

use App\Models\Boleto;

/**
 * Firma el contenido del código QR de un boleto y comprueba que no fue alterado.
 *
 * El QR no lleva datos personales: identifica el boleto y el viaje, y su firma HMAC ata
 * además al pasajero. Cambiar cualquiera de ellos invalida la firma.
 */
class FirmaBoleto
{
    public const PREFIJO = 'FT1';

    public static function firmar(string $uuid, int $idViaje, int $idPasajero, ?string $clave = null): string
    {
        $firma = hash_hmac('sha256', "boleto|{$uuid}|{$idViaje}|{$idPasajero}", $clave ?? self::claves()[0], true);

        return rtrim(strtr(base64_encode($firma), '+/', '-_'), '=');
    }

    /**
     * Texto que se codifica en el QR, o null mientras el boleto no esté firmado.
     */
    public static function contenidoQr(Boleto $boleto): ?string
    {
        if ($boleto->firma === null) {
            return null;
        }

        return implode('.', [self::PREFIJO, $boleto->uuid, $boleto->reserva->id_viaje, $boleto->firma]);
    }

    public static function esContenidoQr(string $texto): bool
    {
        return str_starts_with($texto, self::PREFIJO.'.');
    }

    /**
     * Devuelve el boleto si el contenido leído es auténtico; null si fue alterado o no existe.
     */
    public static function verificar(string $contenido): ?Boleto
    {
        $partes = explode('.', $contenido);

        if (count($partes) !== 4 || $partes[0] !== self::PREFIJO) {
            return null;
        }

        [, $uuid, $idViaje, $firma] = $partes;
        $boleto = Boleto::with('reserva')->where('uuid', $uuid)->first();

        if ($boleto === null || (string) $boleto->reserva->id_viaje !== $idViaje) {
            return null;
        }

        foreach (self::claves() as $clave) {
            if (hash_equals(self::firmar($uuid, (int) $idViaje, $boleto->id_pasajero, $clave), $firma)) {
                return $boleto;
            }
        }

        return null;
    }

    /**
     * La clave vigente primero y después las anteriores, para que rotarla no invalide boletos ya emitidos.
     *
     * @return non-empty-list<string>
     */
    protected static function claves(): array
    {
        return [
            (string) (config('ferrocarril.clave_boletos') ?: config('app.key')),
            ...array_values(array_map(strval(...), (array) config('app.previous_keys'))),
        ];
    }
}
