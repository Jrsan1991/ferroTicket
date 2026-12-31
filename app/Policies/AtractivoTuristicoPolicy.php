<?php

namespace App\Policies;

use App\Models\AtractivoTuristico;
use App\Models\Usuario;

class AtractivoTuristicoPolicy
{
    /**
     * Determinar si el usuario puede listar atractivos turísticos.
     *
     * Los atractivos son visibles para todo usuario autenticado, incluidos los turistas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver el atractivo turístico indicado.
     *
     * Lo que no está autorizado solo lo ven su responsable y quien administra el catálogo.
     */
    public function view(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return $atractivo->estado === AtractivoTuristico::AUTORIZADO
            || $atractivo->id_usuario === $usuario->id_usuario
            || $this->gestionar($usuario);
    }

    /**
     * Determinar si el usuario administra el catálogo turístico.
     */
    public function gestionar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('atractivos.crear')
            || $usuario->tienePermiso('atractivos.editar')
            || $usuario->tienePermiso('atractivos.eliminar')
            || $usuario->tienePermiso('atractivos.acreditar');
    }

    /**
     * Determinar si el usuario puede crear atractivos turísticos.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('atractivos.crear');
    }

    /**
     * Determinar si el usuario puede actualizar el atractivo turístico indicado.
     */
    public function update(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return $usuario->tienePermiso('atractivos.editar');
    }

    /**
     * Determinar si el usuario puede eliminar el atractivo turístico indicado.
     */
    public function delete(Usuario $usuario, AtractivoTuristico $atractivo): bool
    {
        return $usuario->tienePermiso('atractivos.eliminar');
    }

    /**
     * Determinar si el usuario puede aprobar, desactivar o devolver a revisión un atractivo.
     */
    public function acreditar(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('atractivos.acreditar');
    }
}
