<?php

namespace App\Actions\Reservas;

use App\Models\Reserva;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Evita que un formulario enviado dos veces cree dos órdenes: la segunda vez se responde
 * con la orden que ya se creó.
 *
 * El formulario envía una clave propia; sin ella no se comprueba nada.
 */
class SolicitudUnica
{
    /**
     * Huella con la que se guarda la clave. Incluye a quien envía, para que nadie recupere
     * la orden de otro, y a quién viaja, para no confundir dos compras distintas.
     *
     * @param  array<array-key, mixed>  $identificaciones
     */
    public static function huella(mixed $clave, string $propietario, array $identificaciones): ?string
    {
        if (! is_string($clave) || $clave === '') {
            return null;
        }

        return hash('sha256', implode('|', [$propietario, $clave, ...array_filter($identificaciones, is_string(...))]));
    }

    /**
     * Ejecuta la tarea en exclusiva: un segundo envío espera a que termine el primero.
     *
     * @template TResultado
     *
     * @param  Closure(): TResultado  $tarea
     * @return TResultado
     */
    public static function enTurno(?string $huella, Closure $tarea): mixed
    {
        return $huella === null ? $tarea() : Cache::lock("orden:{$huella}", 60)->block(20, $tarea);
    }

    /**
     * La orden que ya se creó con esta huella, si la hay.
     */
    public static function previa(?string $huella): ?Reserva
    {
        return $huella === null ? null : Reserva::where('clave_idempotencia', $huella)->first();
    }
}
