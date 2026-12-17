<?php

namespace App\Policies;

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;

class BitacoraAuditoriaPolicy
{
    /**
     * Determine whether the user can list audit log entries.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('bitacora.ver');
    }

    /**
     * Determine whether the user can view the given audit log entry.
     */
    public function view(Usuario $usuario, BitacoraAuditoria $registro): bool
    {
        return $usuario->tienePermiso('bitacora.ver');
    }
}
