<?php

namespace App\Actions\Pagos;

use App\Exceptions\NotificacionNoValida;
use App\Models\BitacoraAuditoria;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\TransaccionPago;
use Illuminate\Support\Facades\DB;

/**
 * Aplica el resultado que avisa la pasarela: aprobado confirma la venta, rechazado libera
 * los asientos. Recibir dos veces el mismo aviso no tiene efecto.
 */
class ProcesarNotificacionPago
{
    /**
     * @param  array{referencia: string, estado: string, monto: string, token_autorizacion: string|null, mensaje: string|null}  $aviso  Ya autenticado.
     *
     * @throws NotificacionNoValida
     */
    public function __invoke(array $aviso): TransaccionPago
    {
        return DB::transaction(function () use ($aviso): TransaccionPago {
            $transaccion = TransaccionPago::where('referencia', $aviso['referencia'])->lockForUpdate()->first();

            if ($transaccion === null) {
                throw new NotificacionNoValida('El cobro no existe.');
            }

            // Una aprobación nunca se descarta: significa que el dinero salió de la tarjeta.
            $aplicable = match ($aviso['estado']) {
                TransaccionPago::APROBADA => $transaccion->estado !== TransaccionPago::APROBADA,
                default => $transaccion->estado === TransaccionPago::INICIADA,
            };

            if (! $aplicable) {
                return $transaccion;
            }

            $reserva = Reserva::whereKey($transaccion->id_reserva)->lockForUpdate()->firstOrFail();

            $transaccion->update([
                'estado' => $aviso['estado'],
                'token_autorizacion' => $aviso['token_autorizacion'],
                'mensaje' => $aviso['mensaje'],
                'resuelta_en' => now(),
            ]);

            match ($aviso['estado']) {
                TransaccionPago::APROBADA => $this->aprobar($reserva, $transaccion, $aviso['monto']),
                TransaccionPago::RECHAZADA => $this->rechazar($reserva),
                default => $this->abandonar($reserva),
            };

            BitacoraAuditoria::registrar('Cobro', $transaccion, valoresNuevos: $transaccion->only(['referencia', 'estado', 'monto']));

            return $transaccion;
        });
    }

    protected function aprobar(Reserva $reserva, TransaccionPago $transaccion, string $monto): void
    {
        $pago = $reserva->pagos()->create([
            'monto' => $monto,
            'metodo_pago' => 'Tarjeta',
            'referencia_transaccion' => $transaccion->referencia,
            'estado_pago' => 'Pendiente',
        ]);
        $transaccion->update(['id_pago' => $pago->id_pago]);

        $montoEsperado = Tarifa::aCentesimas($monto) === Tarifa::aCentesimas($transaccion->monto);

        if ($reserva->estaPendiente() && $montoEsperado) {
            $reserva->update(['estado_cobro' => 'Aprobado']);
            $pago->aprobar();

            return;
        }

        $this->devolver($reserva, $transaccion, $pago);
    }

    /**
     * El cobro llegó cuando la orden ya no podía confirmarse: se anota y se pide su devolución.
     */
    protected function devolver(Reserva $reserva, TransaccionPago $transaccion, Pago $pago): void
    {
        $pago->update(['estado_pago' => 'Aprobado', 'fecha_pago' => now()]);

        if ($reserva->estaPendiente()) {
            $reserva->cancelar();
        } else {
            Reembolso::solicitar($reserva, 'Cobro recibido cuando la orden ya no estaba pendiente', (float) $pago->monto);
        }

        $reserva->notificarTitular(
            'Cobro por devolver',
            "Recibimos un pago de la orden {$reserva->codigo_reserva} cuando ya no podía confirmarse. Se te devolverá el valor cobrado.",
        );
    }

    protected function rechazar(Reserva $reserva): void
    {
        if (! $reserva->estaPendiente()) {
            return;
        }

        $reserva->update(['estado_cobro' => 'Rechazado']);

        // Con otro cobro abierto, o con dinero ya recibido en taquilla, la orden se conserva.
        if ($reserva->transacciones()->enCurso()->exists()
            || $reserva->pagos()->whereIn('estado_pago', Pago::ESTADOS_QUE_CUENTAN)->exists()) {
            return;
        }

        $reserva->cancelar('PagoRechazado');
        $reserva->notificarTitular(
            'Pago rechazado',
            "El banco rechazó el pago de la orden {$reserva->codigo_reserva}. Sus asientos volvieron a la venta.",
        );
    }

    protected function abandonar(Reserva $reserva): void
    {
        if ($reserva->estaPendiente() && ! $reserva->transacciones()->enCurso()->exists()) {
            $reserva->update(['estado_cobro' => 'SinIniciar']);
        }
    }
}
