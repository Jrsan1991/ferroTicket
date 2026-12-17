<?php

namespace App\Policies;

use App\Models\RutaFerroviaria;
use App\Models\Usuario;

class RutaFerroviariaPolicy
{
    /**
     * Determine whether the user can list railway routes.
     *
     * The route catalogue is visible to every authenticated user, tourists included.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given railway route.
     */
    public function view(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create railway routes.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('rutas.crear');
    }

    /**
     * Determine whether the user can update the given railway route.
     */
    public function update(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return $usuario->tienePermiso('rutas.editar');
    }

    /**
     * Determine whether the user can delete the given railway route.
     */
    public function delete(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return $usuario->tienePermiso('rutas.eliminar');
    }
}
