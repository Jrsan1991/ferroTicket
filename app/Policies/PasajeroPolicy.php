<?php

namespace App\Policies;

use App\Models\Pasajero;
use App\Models\Usuario;

class PasajeroPolicy
{
    /**
     * Determine whether the user can list passengers.
     *
     * Users without the reservas.ver permission only get the passengers of their own reservations.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given passenger.
     */
    public function view(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $this->esTitular($usuario, $pasajero) || $usuario->tienePermiso('reservas.ver');
    }

    /**
     * Determine whether the user can update the given passenger.
     */
    public function update(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $this->esTitular($usuario, $pasajero) || $usuario->tienePermiso('reservas.editar');
    }

    /**
     * Determine whether the user made the passenger's reservation.
     */
    protected function esTitular(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $pasajero->reserva->id_usuario === $usuario->id_usuario;
    }
}
