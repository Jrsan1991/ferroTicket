<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Una notificación de la pasarela sin firma válida, caducada o que no corresponde a ningún cobro.
 */
class NotificacionNoValida extends RuntimeException {}
