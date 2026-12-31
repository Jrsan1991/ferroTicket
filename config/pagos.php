<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cobro electrónico
    |--------------------------------------------------------------------------
    |
    | La tarjeta se escribe siempre en la página de la pasarela: la plataforma
    | solo guarda la referencia y el código de autorización que ella devuelve.
    | "simulada" es un entorno de pruebas propio, sin tarjetas ni dinero, que
    | nunca funciona en producción.
    |
    */

    'pasarela' => env('PASARELA_PAGOS', env('APP_ENV', 'production') === 'production' ? null : 'simulada'),

    // Firma las notificaciones de la pasarela. Sin él se usa la clave de la aplicación.
    'secreto' => env('PASARELA_SECRETO'),

    // Minutos disponibles para completar un cobro una vez iniciado.
    'minutos_para_pagar' => 10,

    // Antigüedad máxima de una notificación, para rechazar reenvíos antiguos.
    'tolerancia_segundos' => 300,

];
