<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Facturación electrónica (SRI)
    |--------------------------------------------------------------------------
    |
    | "simulado" autoriza los comprobantes localmente, sin enviar nada al SRI:
    | no tienen validez tributaria y no funciona en producción. Para emitir de
    | verdad hace falta un conector con el certificado de firma del emisor.
    |
    */

    'servicio' => env('SRI_SERVICIO', env('APP_ENV', 'production') === 'production' ? null : 'simulado'),

    'ambiente' => env('SRI_AMBIENTE', '1'), // 1 pruebas, 2 producción

    'emisor' => [
        'ruc' => env('SRI_RUC', '0000000000001'),
        'razon_social' => env('SRI_RAZON_SOCIAL', 'TREN DE LA LIBERTAD (PRUEBAS)'),
        'nombre_comercial' => env('SRI_NOMBRE_COMERCIAL', 'Tren de la Libertad'),
        'direccion' => env('SRI_DIRECCION', 'Ibarra, Imbabura, Ecuador'),
        'establecimiento' => env('SRI_ESTABLECIMIENTO', '001'),
        'punto_emision' => env('SRI_PUNTO_EMISION', '001'),
        'obligado_contabilidad' => env('SRI_OBLIGADO_CONTABILIDAD', 'NO'),
    ],

    // Desde este total la factura debe identificar a quien compra.
    'limite_consumidor_final' => 50,

    // Envíos fallidos tras los cuales se deja de reintentar solo.
    'max_intentos' => 8,

];
