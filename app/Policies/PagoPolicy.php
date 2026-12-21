<?php

namespace App\Policies;

use App\Models\Pago;
use App\Models\Usuario;

class PagoPolicy
{
    /**
     * Determinar si el usuario puede listar pagos.
     *
     * Los usuarios sin el permiso pagos.ver solo obtienen los pagos de sus propias reservas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver el pago indicado.
     */
    public function view(Usuario $usuario, Pago $pago): bool
    {
        return $pago->reserva->id_usuario === $usuario->id_usuario || $usuario->tienePermiso('pagos.ver');
    }

    /**
     * Determinar si el usuario puede registrar pagos.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.registrar');
    }

    /**
     * Determinar si el usuario puede aprobar o rechazar el pago indicado.
     */
    public function update(Usuario $usuario, Pago $pago): bool
    {
        return $usuario->tienePermiso('pagos.editar');
    }
}
