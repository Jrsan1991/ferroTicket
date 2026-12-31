<?php

namespace App\Policies;

use App\Models\Usuario;

class VentaPolicy
{
    /**
     * Determinar si el usuario puede consultar el registro de ventas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('ventas.registrar') || $usuario->tienePermiso('pagos.ver');
    }

    /**
     * Determinar si el usuario puede vender en la taquilla.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('ventas.registrar');
    }
}
