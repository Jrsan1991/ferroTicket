<?php

namespace App\Actions\Auditoria;

use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\BitacoraAuditoria;
use App\Models\IntentoAcceso;
use Illuminate\Support\Str;

/**
 * Lleva a la bitácora cada intento de acceso y entrega los fallidos al detector.
 */
class RegistrarAcceso
{
    public function __construct(protected DetectorAnomalias $detector) {}

    public function __invoke(IntentoAcceso $intento): void
    {
        $accion = match (true) {
            ! $intento->exitoso => 'Acceso fallido',
            // Un éxito con motivo no es una entrada: es el restablecimiento de la contraseña.
            $intento->motivo !== null => $intento->motivo,
            default => 'Inicio de sesión',
        };

        BitacoraAuditoria::registrarEvento($accion, 'Sesion', array_filter([
            // Si la cuenta no existe solo se guarda una pista del correo probado.
            'correo' => $intento->id_usuario === null ? Str::mask($intento->email, '*', 1, max((int) strpos($intento->email, '@') - 1, 1)) : null,
            'motivo' => $intento->exitoso ? null : $intento->motivo,
        ]), idUsuario: $intento->id_usuario);

        if (! $intento->exitoso) {
            $this->detector->accesoFallido($intento);
        }
    }
}
