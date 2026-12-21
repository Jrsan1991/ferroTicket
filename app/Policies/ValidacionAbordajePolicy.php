<?php

namespace App\Policies;

use App\Models\Usuario;
use App\Models\ValidacionAbordaje;

class ValidacionAbordajePolicy
{
    /**
     * Determinar si el usuario puede listar validaciones de abordaje.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('validaciones.ver');
    }

    /**
     * Determinar si el usuario puede ver la validación de abordaje indicada.
     */
    public function view(Usuario $usuario, ValidacionAbordaje $validacion): bool
    {
        return $usuario->tienePermiso('validaciones.ver');
    }

    /**
     * Determinar si el usuario puede validar boletos en el abordaje.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('validaciones.registrar');
    }
}
