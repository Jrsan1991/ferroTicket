<?php

namespace App\Policies;

use App\Models\Usuario;

class FacturaElectronicaPolicy
{
    /**
     * Determinar si el usuario puede reenviar al SRI una factura pendiente.
     */
    public function reintentar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.editar');
    }
}
