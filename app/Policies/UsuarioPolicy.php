<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\Usuario;

class UsuarioPolicy
{
    /**
     * Determine whether the user can list users.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('usuarios.ver');
    }

    /**
     * Determine whether the user can view the given user.
     */
    public function view(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->is($objetivo) || $usuario->tienePermiso('usuarios.ver');
    }

    /**
     * Determine whether the user can create users.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('usuarios.crear');
    }

    /**
     * Determine whether the user can update the given user.
     *
     * Only an administrator may modify another administrator.
     */
    public function update(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.editar') && $this->puedeGestionar($usuario, $objetivo);
    }

    /**
     * Determine whether the user can delete the given user.
     *
     * Only an administrator may delete another administrator.
     */
    public function delete(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.eliminar') && $this->puedeGestionar($usuario, $objetivo);
    }

    /**
     * Determine whether the user can assign the given role to a user.
     *
     * Only an administrator may grant the administrator role.
     */
    public function asignarRol(Usuario $usuario, Rol $rol): bool
    {
        return ! $rol->esAdministrador() || $usuario->esAdministrador();
    }

    /**
     * Determine whether the user outranks or matches the target user.
     */
    protected function puedeGestionar(Usuario $usuario, Usuario $objetivo): bool
    {
        return ! $objetivo->esAdministrador() || $usuario->esAdministrador();
    }
}
