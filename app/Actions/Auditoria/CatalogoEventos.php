<?php

namespace App\Actions\Auditoria;

use Illuminate\Support\Str;

/**
 * Catálogo de lo que se audita (RF-09.1). Todo registro tiene la misma forma: quién, desde
 * dónde, cuándo, qué acción, sobre qué entidad y en qué módulo.
 *
 * Las operaciones críticas anotan sus valores antes y después. Cualquier otra petición que
 * cambie datos queda anotada igualmente, con el nombre que le corresponda aquí, y los
 * accesos, los rechazos por permisos y las lecturas de QR falsas se anotan donde ocurren.
 */
final class CatalogoEventos
{
    public const ACCESO = 'Acceso';

    public const SEGURIDAD = 'Seguridad';

    public const GENERAL = 'General';

    /**
     * Las entidades de cada módulo.
     *
     * @var array<string, list<string>>
     */
    public const MODULOS = [
        self::ACCESO => ['Sesion', 'Cuenta'],
        'Usuarios' => ['Usuario', 'Rol', 'Permiso'],
        'Operación' => ['RutaFerroviaria', 'Estacion', 'Viaje', 'Frecuencia', 'AtractivoTuristico', 'IncidenciaOperativa', 'Notificacion'],
        'Ventas' => ['Reserva', 'Boleto', 'Pasajero', 'Venta', 'Tarifa', 'ReglaDescuento', 'NotificacionEnviada'],
        'Financiero' => ['Pago', 'TransaccionPago', 'Reembolso', 'FacturaElectronica'],
        'Abordaje' => ['ValidacionAbordaje', 'RegistroAbordaje'],
        'Reportes' => ['Reporte', 'ReporteProgramado', 'InformeForense'],
        'Privacidad' => ['ConsentimientoLopdp', 'DatosPersonales'],
        self::SEGURIDAD => ['Bitacora', 'AlertaSeguridad', 'ReglaAlerta'],
    ];

    /**
     * La entidad sobre la que actúa cada grupo de rutas, según el primer tramo de su nombre.
     *
     * @var array<string, string>
     */
    private const ENTIDADES_DE_RUTA = [
        'usuarios' => 'Usuario',
        'roles' => 'Rol',
        'rutas' => 'RutaFerroviaria',
        'estaciones' => 'Estacion',
        'viajes' => 'Viaje',
        'frecuencias' => 'Frecuencia',
        'atractivos' => 'AtractivoTuristico',
        'incidencias' => 'IncidenciaOperativa',
        'notificaciones' => 'Notificacion',
        'reservas' => 'Reserva',
        'compra' => 'Reserva',
        'ordenes' => 'Reserva',
        'boletos' => 'Boleto',
        'pasajeros' => 'Pasajero',
        'ventas' => 'Venta',
        'tarifas' => 'Tarifa',
        'reglas-descuento' => 'ReglaDescuento',
        'avisos' => 'NotificacionEnviada',
        'pagos' => 'Pago',
        'pasarela' => 'TransaccionPago',
        'reembolsos' => 'Reembolso',
        'facturas' => 'FacturaElectronica',
        'validaciones' => 'ValidacionAbordaje',
        'abordaje' => 'RegistroAbordaje',
        'reportes' => 'Reporte',
        'consentimiento' => 'ConsentimientoLopdp',
        'privacidad' => 'DatosPersonales',
        'bitacora' => 'Bitacora',
        'alertas' => 'AlertaSeguridad',
        'profile' => 'Usuario',
        'user-password' => 'Cuenta',
        'password' => 'Cuenta',
        'two-factor' => 'Cuenta',
        'passkey' => 'Cuenta',
        'verification' => 'Cuenta',
        'segundo-factor' => 'Cuenta',
    ];

    /**
     * Peticiones que ya se anotan por otro lado o que no cambian nada que auditar.
     *
     * @var list<string>
     */
    private const SIN_REGISTRO_PROPIO = [
        // Los accesos se anotan con cada intento, y las altas con su evento.
        'login.store', 'logout', 'register.store', 'two-factor.login.store', 'segundo-factor.store',
        'segundo-factor.reenviar', 'passkey.login', 'passkey.confirm', 'password.confirm.store', 'password.update',
        // Pasos previos a una compra: la compra sí se anota.
        'compra.bloquear', 'compra.liberar', 'compra.cotizar',
        // Cada lectura se anota al aplicarse, y el aviso de la pasarela al procesarse.
        'abordaje.sincronizar', 'webhooks.pagos',
        'boost.browser-logs',
    ];

    public static function moduloDe(string $entidad): string
    {
        foreach (self::MODULOS as $modulo => $entidades) {
            if (in_array($entidad, $entidades, true)) {
                return $modulo;
            }
        }

        return self::GENERAL;
    }

    public static function seRegistraAparte(string $ruta): bool
    {
        return in_array($ruta, self::SIN_REGISTRO_PROPIO, true);
    }

    public static function entidadDeRuta(string $ruta): string
    {
        $grupo = Str::before($ruta, '.');

        return self::ENTIDADES_DE_RUTA[$grupo] ?? Str::studly(Str::singular($grupo));
    }

    /**
     * El nombre de lo que hace una petición: "viajes.destroy" es "Eliminar".
     */
    public static function accionDeRuta(string $ruta): string
    {
        $accion = Str::contains($ruta, '.') ? Str::afterLast($ruta, '.') : $ruta;

        return match ($accion) {
            'store' => 'Crear',
            'update' => 'Actualizar',
            'destroy' => 'Eliminar',
            default => Str::ucfirst(str_replace('-', ' ', $accion)),
        };
    }
}
