<?php

namespace App\Policies;

use App\Models\Pasajero;
use App\Models\Usuario;

class PasajeroPolicy
{
    /**
     * Determinar si el usuario puede listar pasajeros.
     *
     * Los usuarios sin el permiso reservas.ver solo obtienen los pasajeros de sus propias reservas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver el pasajero indicado.
     */
    public function view(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $this->esTitular($usuario, $pasajero) || $usuario->tienePermiso('reservas.ver');
    }

    /**
     * Determinar si el usuario puede actualizar el pasajero indicado.
     */
    public function update(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $this->esTitular($usuario, $pasajero) || $usuario->tienePermiso('reservas.editar');
    }

    /**
     * Determinar si el usuario realizó la reserva del pasajero.
     */
    protected function esTitular(Usuario $usuario, Pasajero $pasajero): bool
    {
        return $pasajero->reserva->id_usuario === $usuario->id_usuario;
    }
}
