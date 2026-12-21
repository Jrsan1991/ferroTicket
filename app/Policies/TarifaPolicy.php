<?php

namespace App\Policies;

use App\Models\Tarifa;
use App\Models\Usuario;

class TarifaPolicy
{
    /**
     * Determinar si el usuario puede listar tarifas.
     *
     * Las tarifas son visibles para todo usuario autenticado, incluidos los turistas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver la tarifa indicada.
     */
    public function view(Usuario $usuario, Tarifa $tarifa): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede crear tarifas.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('tarifas.crear');
    }

    /**
     * Determinar si el usuario puede actualizar la tarifa indicada.
     */
    public function update(Usuario $usuario, Tarifa $tarifa): bool
    {
        return $usuario->tienePermiso('tarifas.editar');
    }

    /**
     * Determinar si el usuario puede eliminar la tarifa indicada.
     */
    public function delete(Usuario $usuario, Tarifa $tarifa): bool
    {
        return $usuario->tienePermiso('tarifas.eliminar');
    }
}
