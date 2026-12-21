<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\Usuario;

class ReservaPolicy
{
    /**
     * Determinar si el usuario puede listar reservas.
     *
     * Los usuarios sin el permiso reservas.ver solo obtienen sus propias reservas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver la reserva indicada.
     */
    public function view(Usuario $usuario, Reserva $reserva): bool
    {
        return $this->esTitular($usuario, $reserva) || $usuario->tienePermiso('reservas.ver');
    }

    /**
     * Determinar si el usuario puede realizar reservas.
     */
    public function create(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede actualizar (cancelar) la reserva indicada.
     */
    public function update(Usuario $usuario, Reserva $reserva): bool
    {
        return $this->esTitular($usuario, $reserva) || $usuario->tienePermiso('reservas.editar');
    }

    /**
     * Determinar si el usuario realizó la reserva.
     */
    protected function esTitular(Usuario $usuario, Reserva $reserva): bool
    {
        return $reserva->id_usuario === $usuario->id_usuario;
    }
}
