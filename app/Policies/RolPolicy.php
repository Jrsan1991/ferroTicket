<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\Usuario;

class RolPolicy
{
    /**
     * Determine whether the user can list roles.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('roles.ver');
    }

    /**
     * Determine whether the user can view the given role.
     */
    public function view(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->tienePermiso('roles.ver');
    }

    /**
     * Determine whether the user can create roles.
     *
     * Managing roles grants permissions, so it is reserved for administrators.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determine whether the user can update the given role.
     */
    public function update(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determine whether the user can delete the given role.
     */
    public function delete(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->esAdministrador();
    }
}
