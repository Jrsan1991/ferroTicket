<?php

namespace App\Policies;

use App\Models\Pago;
use App\Models\Usuario;

class PagoPolicy
{
    /**
     * Determine whether the user can list payments.
     *
     * Users without the pagos.ver permission only get the payments of their own reservations.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given payment.
     */
    public function view(Usuario $usuario, Pago $pago): bool
    {
        return $pago->reserva->id_usuario === $usuario->id_usuario || $usuario->tienePermiso('pagos.ver');
    }

    /**
     * Determine whether the user can register payments.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('pagos.registrar');
    }

    /**
     * Determine whether the user can approve or reject the given payment.
     */
    public function update(Usuario $usuario, Pago $pago): bool
    {
        return $usuario->tienePermiso('pagos.editar');
    }
}
