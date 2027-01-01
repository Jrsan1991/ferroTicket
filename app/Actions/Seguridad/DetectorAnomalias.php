<?php

namespace App\Actions\Seguridad;

use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\IntentoAcceso;
use App\Models\ReglaAlerta;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use App\Notifications\AlertaDetectada;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/**
 * Motor de detección (RF-09.3). Cada hecho sospechoso se cuenta dentro de la ventana de su
 * regla; al alcanzar el umbral se abre una alerta y se avisa por correo y en el panel.
 * Mientras esa alerta siga abierta, las repeticiones la engrosan sin volver a avisar.
 */
class DetectorAnomalias
{
    public function accesoFallido(IntentoAcceso $intento): void
    {
        $ip = $intento->direccion_ip;
        $origen = $ip === null ? '' : " desde la dirección {$ip}";

        if ($intento->bloqueado_hasta !== null) {
            $this->evaluar(
                'cuenta_bloqueada',
                "correo:{$intento->email}",
                fn (): int => 1,
                'Cuenta bloqueada por intentos fallidos',
                "Se bloqueó el acceso de {$intento->email} tras varios intentos fallidos{$origen}.",
                $intento->id_usuario,
                $ip,
            );
        }

        if ($ip !== null) {
            $this->evaluar(
                'fuerza_bruta',
                "ip:{$ip}",
                fn (CarbonInterface $desde): int => IntentoAcceso::where('direccion_ip', $ip)
                    ->where('exitoso', false)
                    ->where('created_at', '>=', $desde)
                    ->count(),
                'Posible ataque de fuerza bruta',
                "Accesos fallidos repetidos desde la dirección {$ip}.",
                ip: $ip,
            );
        }
    }

    /**
     * Un QR que el sistema no firmó, leído en el andén o sincronizado desde un escáner.
     */
    public function qrFraudulento(?int $idUsuario, ?string $idDispositivo): void
    {
        BitacoraAuditoria::registrarEvento('QR inválido', 'ValidacionAbordaje', array_filter(['dispositivo' => $idDispositivo]));

        $this->evaluar(
            'qr_fraudulento',
            "usuario:{$idUsuario}",
            fn (CarbonInterface $desde): int => BitacoraAuditoria::where('accion', 'QR inválido')
                ->where('id_usuario', $idUsuario)
                ->where('created_at', '>=', $desde)
                ->count(),
            'Lectura de un QR falso o alterado',
            'Se leyó en el control de abordaje un código QR que el sistema no firmó.',
            $idUsuario,
            request()->ip(),
        );
    }

    public function abordajeRechazado(ValidacionAbordaje $validacion): void
    {
        $this->evaluar(
            'abordaje_rechazado',
            "usuario:{$validacion->id_usuario}",
            fn (CarbonInterface $desde): int => ValidacionAbordaje::where('id_usuario', $validacion->id_usuario)
                ->where('resultado', 'Rechazado')
                ->where('created_at', '>=', $desde)
                ->count(),
            'Rechazos reiterados al abordar',
            "Varias lecturas rechazadas seguidas en el control de {$validacion->estacion}.",
            $validacion->id_usuario,
            request()->ip(),
        );
    }

    public function accesoDenegado(?int $idUsuario, ?string $ip): void
    {
        $this->evaluar(
            'acceso_denegado',
            $idUsuario !== null ? "usuario:{$idUsuario}" : "ip:{$ip}",
            fn (CarbonInterface $desde): int => BitacoraAuditoria::where('accion', 'Acceso denegado')
                ->when(
                    $idUsuario !== null,
                    fn (Builder $consulta) => $consulta->where('id_usuario', $idUsuario),
                    fn (Builder $consulta) => $consulta->whereNull('id_usuario')->where('direccion_ip', $ip),
                )
                ->where('created_at', '>=', $desde)
                ->count(),
            'Intentos repetidos sin permiso',
            'Se rechazaron varias peticiones seguidas a funciones que el rol no permite.',
            $idUsuario,
            $ip,
        );
    }

    /**
     * Un intento de cambiar o borrar la bitácora, o una cadena de integridad que ya no cuadra.
     */
    public function bitacoraAlterada(string $detalle, ?int $idRegistro = null): void
    {
        BitacoraAuditoria::registrarEvento('Intento de alteración', 'Bitacora', ['detalle' => $detalle], idEntidad: $idRegistro);

        $this->evaluar(
            'bitacora_alterada',
            'bitacora',
            fn (): int => 1,
            'Alteración de la bitácora de auditoría',
            $detalle,
            Auth::id() === null ? null : (int) Auth::id(),
            request()->ip(),
        );
    }

    /**
     * @param  Closure(CarbonInterface): int  $contar  Cuántas veces ocurrió desde el momento dado.
     */
    protected function evaluar(
        string $regla,
        string $clave,
        Closure $contar,
        string $titulo,
        string $descripcion,
        ?int $idUsuario = null,
        ?string $ip = null,
    ): void {
        $config = ReglaAlerta::where('clave', $regla)->where('activa', true)->first();

        if ($config === null) {
            return;
        }

        $cantidad = $contar(now()->subMinutes($config->ventana_minutos));

        if ($cantidad < $config->umbral) {
            return;
        }

        $clave = Str::limit($clave, 150, '');

        $nueva = DB::transaction(function () use ($config, $clave, $cantidad, $titulo, $descripcion, $idUsuario, $ip): ?AlertaSeguridad {
            $abierta = AlertaSeguridad::where('regla', $config->clave)
                ->where('clave', $clave)
                ->where('estado', '!=', AlertaSeguridad::RESUELTA)
                ->first();

            if ($abierta !== null) {
                $abierta->update(['ocurrencias' => $abierta->ocurrencias + 1, 'ultima_deteccion_en' => now()]);

                return null;
            }

            return AlertaSeguridad::create([
                'regla' => $config->clave,
                'severidad' => $config->severidad,
                'titulo' => $titulo,
                'descripcion' => Str::limit($descripcion, 497),
                'clave' => $clave,
                'direccion_ip' => $ip,
                'id_usuario' => $idUsuario,
                'ocurrencias' => $cantidad,
                'detectada_en' => now(),
                'ultima_deteccion_en' => now(),
            ]);
        });

        if ($nueva !== null) {
            $this->notificar($nueva);
        }
    }

    /**
     * Avisa a quienes atienden alertas, después de responder y sin que un fallo del correo
     * estorbe a lo que se estaba haciendo.
     */
    protected function notificar(AlertaSeguridad $alerta): void
    {
        $destinatarios = Usuario::query()
            ->where('activo', true)
            ->whereHas('rol', fn (Builder $rol) => $rol->where(fn (Builder $condicion) => $condicion
                ->where('tipo_rol', 'Administrador')
                ->orWhereHas('permisosAsignados', fn (Builder $permiso) => $permiso->where('clave', 'alertas.gestionar'))))
            ->get();

        if ($destinatarios->isEmpty()) {
            return;
        }

        DB::afterCommit(fn () => defer(
            fn () => rescue(fn () => Notification::send($destinatarios, new AlertaDetectada($alerta))),
            always: true,
        ));
    }
}
