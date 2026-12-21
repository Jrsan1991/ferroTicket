<?php

namespace App\Policies;

use App\Models\Boleto;
use App\Models\Usuario;

class BoletoPolicy
{
    /**
     * Determinar si el usuario puede listar boletos.
     *
     * Los usuarios sin el permiso boletos.ver solo obtienen los boletos de sus propias reservas.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver el boleto indicado.
     */
    public function view(Usuario $usuario, Boleto $boleto): bool
    {
        return $boleto->reserva->id_usuario === $usuario->id_usuario || $usuario->tienePermiso('boletos.ver');
    }

    /**
     * Determinar si el usuario puede anular el boleto indicado.
     */
    public function anular(Usuario $usuario, Boleto $boleto): bool
    {
        return $usuario->tienePermiso('boletos.anular');
    }
}
