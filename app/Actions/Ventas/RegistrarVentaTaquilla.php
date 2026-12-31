<?php

namespace App\Actions\Ventas;

use App\Actions\Reservas\CrearOrden;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;

/**
 * Vende en la taquilla: crea la orden, cobra y emite los boletos de una sola vez.
 */
class RegistrarVentaTaquilla
{
    public function __construct(protected CrearOrden $crearOrden) {}

    /**
     * @param  array<int, array<string, mixed>>  $pasajeros  Datos ya validados.
     * @param  array{metodo_pago: string, referencia_transaccion?: string|null, caja: string}  $cobro
     * @param  array<string, mixed>  $contacto
     * @param  array<int, int>|null  $idsAsiento
     */
    public function __invoke(
        Viaje $viaje,
        array $pasajeros,
        array $cobro,
        Usuario $operador,
        array $contacto = [],
        ?array $idsAsiento = null,
    ): Reserva {
        return ($this->crearOrden)(
            $viaje,
            $pasajeros,
            [...$contacto, 'id_usuario' => null, 'canal' => 'Taquilla'],
            $idsAsiento,
            completar: function (Reserva $reserva) use ($cobro, $operador): void {
                $pago = $reserva->pagos()->create([
                    'id_usuario' => $operador->id_usuario,
                    'monto' => $reserva->monto_total,
                    'metodo_pago' => $cobro['metodo_pago'],
                    'referencia_transaccion' => $cobro['referencia_transaccion'] ?? null,
                    'estado_pago' => 'Pendiente',
                ]);

                $pago->aprobar();
                $pago->reserva->venta()->update(['caja' => $cobro['caja']]);
                $reserva->refresh();
            },
        );
    }
}
