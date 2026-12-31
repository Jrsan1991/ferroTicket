<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\Usuario;

class RolPolicy
{
    /**
     * Determinar si el usuario puede listar roles.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('roles.ver');
    }

    /**
     * Determinar si el usuario puede ver el rol indicado.
     */
    public function view(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->tienePermiso('roles.ver');
    }

    /**
     * Determinar si el usuario puede crear roles.
     *
     * La gestión de roles otorga permisos, por lo que está reservada para administradores.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determinar si el usuario puede actualizar el rol indicado.
     */
    public function update(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determinar si el usuario puede eliminar el rol indicado.
     */
    public function delete(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determinar si el usuario puede editar la matriz de permisos.
     */
    public function asignarPermisos(Usuario $usuario): bool
    {
        return $usuario->esAdministrador();
    }
}
