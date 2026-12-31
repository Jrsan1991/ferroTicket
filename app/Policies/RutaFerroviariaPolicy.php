<?php

namespace App\Policies;

use App\Models\RutaFerroviaria;
use App\Models\Usuario;

class RutaFerroviariaPolicy
{
    /**
     * Determinar si el usuario puede listar rutas ferroviarias.
     *
     * El catálogo de rutas es visible para todo usuario autenticado, incluidos los turistas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver la ruta ferroviaria indicada.
     *
     * Las rutas inactivas no están publicadas: solo las ve quien las administra.
     */
    public function view(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return $ruta->estado_ruta === 'Activa' || $this->gestionar($usuario);
    }

    /**
     * Determinar si el usuario administra el módulo de rutas.
     */
    public function gestionar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('rutas.crear')
            || $usuario->tienePermiso('rutas.editar')
            || $usuario->tienePermiso('rutas.eliminar');
    }

    /**
     * Determinar si el usuario puede crear rutas ferroviarias.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('rutas.crear');
    }

    /**
     * Determinar si el usuario puede actualizar la ruta ferroviaria indicada.
     */
    public function update(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return $usuario->tienePermiso('rutas.editar');
    }

    /**
     * Determinar si el usuario puede eliminar la ruta ferroviaria indicada.
     */
    public function delete(Usuario $usuario, RutaFerroviaria $ruta): bool
    {
        return $usuario->tienePermiso('rutas.eliminar');
    }
}
