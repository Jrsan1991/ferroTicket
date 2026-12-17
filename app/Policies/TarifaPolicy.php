<?php

namespace App\Policies;

use App\Models\Tarifa;
use App\Models\Usuario;

class TarifaPolicy
{
    /**
     * Determine whether the user can list fares.
     *
     * Fares are visible to every authenticated user, tourists included.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given fare.
     */
    public function view(Usuario $usuario, Tarifa $tarifa): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create fares.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('tarifas.crear');
    }

    /**
     * Determine whether the user can update the given fare.
     */
    public function update(Usuario $usuario, Tarifa $tarifa): bool
    {
        return $usuario->tienePermiso('tarifas.editar');
    }

    /**
     * Determine whether the user can delete the given fare.
     */
    public function delete(Usuario $usuario, Tarifa $tarifa): bool
    {
        return $usuario->tienePermiso('tarifas.eliminar');
    }
}
