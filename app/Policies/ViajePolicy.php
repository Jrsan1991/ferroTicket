<?php

namespace App\Policies;

use App\Models\Usuario;
use App\Models\Viaje;

class ViajePolicy
{
    /**
     * Determinar si el usuario puede listar viajes.
     *
     * La programación de viajes es visible para todo usuario autenticado, incluidos los turistas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver el viaje indicado.
     */
    public function view(Usuario $usuario, Viaje $viaje): bool
    {
        return true;
    }

    /**
     * El manifiesto tiene datos de pasajeros: lo ve quien opera o controla el viaje.
     */
    public function verManifiesto(Usuario $usuario, Viaje $viaje): bool
    {
        return $usuario->tienePermiso('incidencias.ver') || $usuario->tienePermiso('validaciones.ver');
    }

    /**
     * Determinar si el usuario puede crear viajes.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('viajes.crear');
    }

    /**
     * Determinar si el usuario puede actualizar el viaje indicado.
     */
    public function update(Usuario $usuario, Viaje $viaje): bool
    {
        return $usuario->tienePermiso('viajes.editar');
    }

    /**
     * Determinar si el usuario puede eliminar el viaje indicado.
     */
    public function delete(Usuario $usuario, Viaje $viaje): bool
    {
        return $usuario->tienePermiso('viajes.eliminar');
    }
}
