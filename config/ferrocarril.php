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

];
