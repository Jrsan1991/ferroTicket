<?php

namespace App\Policies;

use App\Models\NotificacionEnviada;
use App\Models\Usuario;

class NotificacionEnviadaPolicy
{
    /**
     * El registro tiene direcciones de pasajeros: lo ve quien puede enviar notificaciones.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('notificaciones.enviar');
    }

    /**
     * Determinar si el usuario puede volver a enviar un correo.
     */
    public function update(Usuario $usuario, NotificacionEnviada $envio): bool
    {
        return $usuario->tienePermiso('notificaciones.enviar');
    }
}
