<?php

namespace App\Policies;

use App\Models\Usuario;
use App\Models\ValidacionAbordaje;

class ValidacionAbordajePolicy
{
    /**
     * Determine whether the user can list boarding validations.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('validaciones.ver');
    }

    /**
     * Determine whether the user can view the given boarding validation.
     */
    public function view(Usuario $usuario, ValidacionAbordaje $validacion): bool
    {
        return $usuario->tienePermiso('validaciones.ver');
    }

    /**
     * Determine whether the user can validate tickets at boarding.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('validaciones.registrar');
    }
}
