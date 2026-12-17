<?php

namespace App\Policies;

use App\Models\Boleto;
use App\Models\Usuario;

class BoletoPolicy
{
    /**
     * Determine whether the user can list tickets.
     *
     * Users without the boletos.ver permission only get the tickets of their own reservations.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given ticket.
     */
    public function view(Usuario $usuario, Boleto $boleto): bool
    {
        return $boleto->reserva->id_usuario === $usuario->id_usuario || $usuario->tienePermiso('boletos.ver');
    }

    /**
     * Determine whether the user can void the given ticket.
     */
    public function anular(Usuario $usuario, Boleto $boleto): bool
    {
        return $usuario->tienePermiso('boletos.anular');
    }
}
