<?php

namespace App\Actions\Abordaje;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Firma el padrón que el escáner descarga, con ECDSA P-256, para que el dispositivo
 * pueda comprobar sin conexión que nadie lo modificó.
 *
 * La clave privada se deriva de la clave de la aplicación: no hay un archivo que generar
 * ni que copiar entre servidores. El dispositivo solo recibe la clave pública.
 */
class FirmaPadron
{
    /**
     * @return string La firma en base64url, como r||s, que es lo que espera WebCrypto.
     */
    public static function firmar(string $contenido): string
    {
        if (! openssl_sign($contenido, $firma, self::clavePrivada(), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('No se pudo firmar el padrón de abordaje.');
        }

        return self::base64Url(self::deDerACrudo($firma));
    }

    /**
     * La clave pública en formato JWK.
     *
     * @return array{kty: string, crv: string, x: string, y: string}
     */
    public static function clavePublica(): array
    {
        $detalles = openssl_pkey_get_details(self::clavePrivada());

        if ($detalles === false || ! isset($detalles['ec']['x'], $detalles['ec']['y'])) {
            throw new RuntimeException('No se pudo obtener la clave pública del padrón.');
        }

        return [
            'kty' => 'EC',
            'crv' => 'P-256',
            'x' => self::base64Url(str_pad($detalles['ec']['x'], 32, "\x00", STR_PAD_LEFT)),
            'y' => self::base64Url(str_pad($detalles['ec']['y'], 32, "\x00", STR_PAD_LEFT)),
        ];
    }

    protected static function clavePrivada(): OpenSSLAsymmetricKey
    {
        $secreto = (string) (config('ferrocarril.clave_boletos') ?: config('app.key'));
        $escalar = hash_hkdf('sha256', $secreto, 32, 'padron-abordaje');
        // Con el bit alto en cero el escalar siempre queda por debajo del orden de la curva.
        $escalar[0] = chr(ord($escalar[0]) & 0x7F);

        // ECPrivateKey (RFC 5915) con la curva prime256v1; la pública la calcula OpenSSL.
        $der = "\x30\x31\x02\x01\x01\x04\x20{$escalar}\xa0\x0a\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
        $pem = "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";

        $clave = openssl_pkey_get_private($pem);

        if ($clave === false) {
            throw new RuntimeException('No se pudo preparar la clave de firma del padrón.');
        }

        return $clave;
    }

    /**
     * De la SEQUENCE DER de OpenSSL a los dos enteros de 32 bytes, uno tras otro.
     */
    protected static function deDerACrudo(string $der): string
    {
        $posicion = 2;
        $crudo = '';

        // Con P-256 todas las longitudes caben en un byte.
        for ($i = 0; $i < 2; $i++) {
            $largo = ord($der[$posicion + 1]);
            $entero = ltrim(substr($der, $posicion + 2, $largo), "\x00");
            $crudo .= str_pad($entero, 32, "\x00", STR_PAD_LEFT);
            $posicion += 2 + $largo;
        }

        return $crudo;
    }

    protected static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
