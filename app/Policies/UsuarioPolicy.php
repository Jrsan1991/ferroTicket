<?php

namespace App\Policies;

use App\Models\Rol;
use App\Models\Usuario;

class UsuarioPolicy
{
    /**
     * Determinar si el usuario puede listar usuarios.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('usuarios.ver');
    }

    /**
     * Determinar si el usuario puede ver el usuario indicado.
     */
    public function view(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->is($objetivo) || $usuario->tienePermiso('usuarios.ver');
    }

    /**
     * Determinar si el usuario puede crear usuarios.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('usuarios.crear');
    }

    /**
     * Determinar si el usuario puede actualizar el usuario indicado.
     *
     * Solo un administrador puede modificar a otro administrador.
     */
    public function update(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.editar') && $this->puedeGestionar($usuario, $objetivo);
    }

    /**
     * Determinar si el usuario puede eliminar el usuario indicado.
     *
     * Solo un administrador puede eliminar a otro administrador.
     */
    public function delete(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.eliminar') && $this->puedeGestionar($usuario, $objetivo);
    }

    /**
     * Determinar si el usuario puede asignar el rol indicado a un usuario.
     *
     * Solo un administrador puede otorgar el rol de administrador.
     */
    public function asignarRol(Usuario $usuario, Rol $rol): bool
    {
        return ! $rol->esAdministrador() || $usuario->esAdministrador();
    }

    /**
     * Determinar si el usuario tiene igual o mayor jerarquía que el usuario objetivo.
     */
    protected function puedeGestionar(Usuario $usuario, Usuario $objetivo): bool
    {
        return ! $objetivo->esAdministrador() || $usuario->esAdministrador();
    }
}
