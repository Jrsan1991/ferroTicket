<?php

namespace App\Policies;

use App\Models\Reserva;
use App\Models\Usuario;

class ReservaPolicy
{
    /**
     * Determine whether the user can list reservations.
     *
     * Users without the reservas.ver permission only get their own reservations.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given reservation.
     */
    public function view(Usuario $usuario, Reserva $reserva): bool
    {
        return $this->esTitular($usuario, $reserva) || $usuario->tienePermiso('reservas.ver');
    }

    /**
     * Determine whether the user can make reservations.
     */
    public function create(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can update (cancel) the given reservation.
     */
    public function update(Usuario $usuario, Reserva $reserva): bool
    {
        return $this->esTitular($usuario, $reserva) || $usuario->tienePermiso('reservas.editar');
    }

    /**
     * Determine whether the user made the reservation.
     */
    protected function esTitular(Usuario $usuario, Reserva $reserva): bool
    {
        return $reserva->id_usuario === $usuario->id_usuario;
    }
}
