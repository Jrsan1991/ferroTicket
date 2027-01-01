<?php

namespace App\Policies;

use App\Models\ReporteProgramado;
use App\Models\Usuario;

/**
 * Programar un envío es exportar datos hacia fuera: pide el mismo permiso que descargarlos.
 */
class ReporteProgramadoPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('reportes.exportar');
    }

    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('reportes.exportar');
    }

    public function update(Usuario $usuario, ReporteProgramado $programado): bool
    {
        return $usuario->tienePermiso('reportes.exportar');
    }

    public function delete(Usuario $usuario, ReporteProgramado $programado): bool
    {
        return $usuario->tienePermiso('reportes.exportar');
    }
}
