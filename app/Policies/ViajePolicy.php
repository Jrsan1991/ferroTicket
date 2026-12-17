<?php

namespace App\Policies;

use App\Models\Usuario;
use App\Models\Viaje;

class ViajePolicy
{
    /**
     * Determine whether the user can list trips.
     *
     * The trip schedule is visible to every authenticated user, tourists included.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given trip.
     */
    public function view(Usuario $usuario, Viaje $viaje): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create trips.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('viajes.crear');
    }

    /**
     * Determine whether the user can update the given trip.
     */
    public function update(Usuario $usuario, Viaje $viaje): bool
    {
        return $usuario->tienePermiso('viajes.editar');
    }

    /**
     * Determine whether the user can delete the given trip.
     */
    public function delete(Usuario $usuario, Viaje $viaje): bool
    {
        return $usuario->tienePermiso('viajes.eliminar');
    }
}
