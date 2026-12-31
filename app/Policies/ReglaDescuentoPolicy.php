<?php

namespace App\Policies;

use App\Models\ReglaDescuento;
use App\Models\Usuario;

/**
 * Las reglas de descuento forman parte del módulo de tarifas y usan sus mismos permisos.
 */
class ReglaDescuentoPolicy
{
    /**
     * Determinar si el usuario puede listar las reglas de descuento.
     *
     * Los descuentos de ley son información pública para quien tiene cuenta.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede crear reglas de descuento.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('tarifas.crear');
    }

    /**
     * Determinar si el usuario puede actualizar la regla indicada.
     */
    public function update(Usuario $usuario, ReglaDescuento $regla): bool
    {
        return $usuario->tienePermiso('tarifas.editar');
    }
}
