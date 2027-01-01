<?php

namespace App\Policies;

use App\Models\AlertaSeguridad;
use App\Models\Usuario;

class AlertaSeguridadPolicy
{
    /**
     * Determinar si el usuario puede ver el panel de alertas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('alertas.ver');
    }

    public function view(Usuario $usuario, AlertaSeguridad $alerta): bool
    {
        return $usuario->tienePermiso('alertas.ver');
    }

    /**
     * Determinar si el usuario puede atender una alerta.
     */
    public function update(Usuario $usuario, AlertaSeguridad $alerta): bool
    {
        return $usuario->tienePermiso('alertas.gestionar');
    }

    /**
     * Determinar si el usuario puede cambiar los umbrales de detección.
     */
    public function configurar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('alertas.gestionar');
    }
}
