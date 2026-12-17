<?php

namespace App\Policies;

use App\Models\AtractivoTuristico;
use App\Models\Usuario;

class AtractivoTuristicoPolicy
{
    /**
     * Determine whether the user can list tourist attractions.
     *
     * Attractions are visible to every authenticated user, tourists included.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given tourist attraction.
     */
    public function view(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return true;
    }

    /**
     * Determine whether the user can create tourist attractions.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('atractivos.crear');
    }

    /**
     * Determine whether the user can update the given tourist attraction.
     */
    public function update(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return $usuario->tienePermiso('atractivos.editar');
    }

    /**
     * Determine whether the user can delete the given tourist attraction.
     */
    public function delete(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return $usuario->tienePermiso('atractivos.eliminar');
    }

    /**
     * Determine whether the user can grant or revoke the official accreditation of attractions.
     */
    public function acreditar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('atractivos.acreditar');
    }
}
