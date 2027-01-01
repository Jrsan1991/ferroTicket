<?php

namespace App\Policies;

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;

class BitacoraAuditoriaPolicy
{
    /**
     * Determinar si el usuario puede listar los registros de la bitácora de auditoría.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('bitacora.ver');
    }

    /**
     * Determinar si el usuario puede ver el registro de la bitácora de auditoría indicado.
     */
    public function view(Usuario $usuario, BitacoraAuditoria $registro): bool
    {
        return $usuario->tienePermiso('bitacora.ver');
    }

    /**
     * Determinar si el usuario puede sacar informes forenses de la bitácora.
     */
    public function export(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('bitacora.exportar');
    }
}
