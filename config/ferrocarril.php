<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Operación del Tren de la Libertad
    |--------------------------------------------------------------------------
    |
    | Los horarios se guardan en UTC. "zona_horaria" es la hora local en la que
    | se programan las frecuencias, se muestran los mensajes y se evalúa qué
    | tarifa rige cada día.
    |
    */

    'zona_horaria' => 'America/Guayaquil',

    // Duración asumida para un viaje cuando no se indica la hora de llegada.
    'duracion_minutos' => 120,

    // Asientos por vagón al generar el inventario de un viaje.
    'asientos_por_vagon' => 40,

    // Límites al configurar la composición de un viaje.
    'max_vagones' => 20,
    'max_asientos_por_vagon' => 100,

    // Nombre del convoy cuando no se indica otro.
    'convoy' => 'Convoy 1',

    // Minutos que se retienen los asientos elegidos mientras se completan los datos.
    'minutos_bloqueo' => 10,

    // Máximo de pasajeros por orden. Las agencias autorizadas pueden comprar en lote.
    'max_pasajeros' => 10,
    'max_pasajeros_grupo' => 40,

    // Tope de asientos retenidos a la vez desde una misma dirección IP, contra el acaparamiento.
    'max_bloqueos_por_ip' => 60,

    // IVA sobre el importe ya descontado. El transporte terrestre de pasajeros grava 0 %
    // (LRTI, art. 56); si el servicio se clasifica como turístico, poner la tarifa general.
    'porcentaje_iva' => env('FERROCARRIL_IVA', 0),

    // Edades, a la fecha del viaje, que dan derecho a las categorías por edad.
    'edad_maxima_nino' => 11,
    'edad_minima_tercera_edad' => 65,

    // Categorías que exigen adjuntar un documento de respaldo.
    'categorias_con_respaldo' => ['Discapacidad', 'Estudiante'],

    // Firma el código QR de los boletos. Sin ella se usa la clave de la aplicación.
    'clave_boletos' => env('BOLETOS_CLAVE'),

    // Intentos de envío de un correo a un pasajero antes de darlo por fallido.
    'max_intentos_avisos' => 6,

];
