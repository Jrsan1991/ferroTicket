<?php

namespace App\Policies;

use App\Models\Frecuencia;
use App\Models\Usuario;

/**
 * Las frecuencias forman parte del módulo de viajes y usan sus mismos permisos.
 */
class FrecuenciaPolicy
{
    /**
     * Determinar si el usuario puede programar viajes recurrentes.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('viajes.crear');
    }

    /**
     * Determinar si el usuario puede anular la frecuencia indicada.
     */
    public function delete(Usuario $usuario, Frecuencia $frecuencia): bool
    {
        return $usuario->tienePermiso('viajes.eliminar');
    }
}
