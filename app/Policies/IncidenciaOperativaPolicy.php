<?php

namespace App\Policies;

use App\Models\IncidenciaOperativa;
use App\Models\Usuario;

class IncidenciaOperativaPolicy
{
    /**
     * Determine whether the user can list operational incidents.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('incidencias.ver');
    }

    /**
     * Determine whether the user can view the given operational incident.
     */
    public function view(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.ver');
    }

    /**
     * Determine whether the user can report operational incidents.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('incidencias.crear');
    }

    /**
     * Determine whether the user can update the given operational incident.
     */
    public function update(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.editar');
    }

    /**
     * Determine whether the user can delete the given operational incident.
     */
    public function delete(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.eliminar');
    }
}
