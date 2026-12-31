<?php

namespace App\Policies;

use App\Models\Estacion;
use App\Models\Usuario;

/**
 * Las estaciones forman parte del módulo de rutas y usan sus mismos permisos.
 */
class EstacionPolicy
{
    /**
     * Determinar si el usuario puede administrar el catálogo de estaciones.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('rutas.crear')
            || $usuario->tienePermiso('rutas.editar')
            || $usuario->tienePermiso('rutas.eliminar');
    }

    /**
     * Determinar si el usuario puede crear estaciones.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('rutas.crear');
    }

    /**
     * Determinar si el usuario puede actualizar la estación indicada.
     */
    public function update(Usuario $usuario, Estacion $estacion): bool
    {
        return $usuario->tienePermiso('rutas.editar');
    }

    /**
     * Determinar si el usuario puede eliminar la estación indicada.
     */
    public function delete(Usuario $usuario, Estacion $estacion): bool
    {
        return $usuario->tienePermiso('rutas.eliminar');
    }
}
