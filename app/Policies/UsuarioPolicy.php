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
     * Solo puede modificarse una cuenta que no tenga más privilegios que los propios.
     */
    public function update(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.editar') && $this->puedeGestionar($usuario, $objetivo);
    }

    /**
     * Determinar si el usuario puede dar de baja la cuenta indicada.
     *
     * Aplica la misma jerarquía que la edición y nadie puede darse de baja a sí mismo desde
     * este módulo.
     */
    public function delete(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->tienePermiso('usuarios.eliminar')
            && $this->puedeGestionar($usuario, $objetivo)
            && ! $usuario->is($objetivo)
            && $objetivo->activo;
    }

    /**
     * Determinar si el usuario puede cambiar el rol de una cuenta existente.
     */
    public function cambiarRol(Usuario $usuario, Usuario $objetivo): bool
    {
        return $usuario->esAdministrador();
    }

    /**
     * Determinar si el usuario puede asignar el rol indicado a un usuario.
     *
     * Solo un administrador puede otorgar un rol que conceda privilegios.
     */
    public function asignarRol(Usuario $usuario, Rol $rol): bool
    {
        return $usuario->esAdministrador() || (! $rol->esAdministrador() && empty($rol->permisos));
    }

    /**
     * Determinar si el usuario tiene igual o mayor jerarquía que el usuario objetivo.
     *
     * Quien no es administrador solo gestiona cuentas cuyos permisos también tiene; de lo contrario
     * podría cambiar la contraseña de una cuenta con más privilegios y entrar con ella.
     */
    protected function puedeGestionar(Usuario $usuario, Usuario $objetivo): bool
    {
        if ($usuario->esAdministrador() || $usuario->is($objetivo)) {
            return true;
        }

        return ! $objetivo->esAdministrador()
            && array_diff($objetivo->rol->permisos, $usuario->rol->permisos) === [];
    }
}
