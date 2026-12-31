<?php

namespace App\Policies;

use App\Models\Usuario;

class ReembolsoPolicy
{
    /**
     * Determinar si el usuario puede consultar las devoluciones.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.ver');
    }

    /**
     * Determinar si el usuario puede pedir una devolución.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.editar');
    }

    /**
     * Determinar si el usuario puede autorizar o rechazar una devolución.
     */
    public function resolver(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.reembolsar');
    }
}
