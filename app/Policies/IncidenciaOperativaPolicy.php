<?php

namespace App\Policies;

use App\Models\IncidenciaOperativa;
use App\Models\Usuario;

class IncidenciaOperativaPolicy
{
    /**
     * Determinar si el usuario puede listar incidencias operativas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('incidencias.ver');
    }

    /**
     * Determinar si el usuario puede ver la incidencia operativa indicada.
     */
    public function view(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.ver');
    }

    /**
     * Determinar si el usuario puede reportar incidencias operativas.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('incidencias.crear');
    }

    /**
     * Determinar si el usuario puede actualizar la incidencia operativa indicada.
     */
    public function update(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.editar');
    }

    /**
     * Determinar si el usuario puede eliminar la incidencia operativa indicada.
     */
    public function delete(Usuario $usuario, IncidenciaOperativa $incidencia): bool
    {
        return $usuario->tienePermiso('incidencias.eliminar');
    }
}
