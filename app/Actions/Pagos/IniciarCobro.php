<?php

namespace App\Actions\Pagos;

use App\Actions\Facturacion\DatosFiscales;
use App\Actions\Reservas\LiberarVencidas;
use App\Models\Reserva;
use App\Models\TransaccionPago;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pasa una orden vigente a "pago en curso". Solo una orden que todavía puede cobrarse
 * llega a la pasarela, y pulsar dos veces reutiliza el mismo cobro.
 */
class IniciarCobro
{
    public function __construct(
        protected Pasarela $pasarela,
        protected LiberarVencidas $liberarVencidas,
        protected DatosFiscales $datosFiscales,
    ) {}

    /**
     * @param  array<string, mixed>  $fiscal  Datos de facturación ya validados.
     *
     * @throws ValidationException
     */
    public function __invoke(Reserva $reserva, array $fiscal): TransaccionPago
    {
        ($this->liberarVencidas)($reserva->id_viaje);

        return DB::transaction(function () use ($reserva, $fiscal): TransaccionPago {
            $reserva = Reserva::with('viaje')->whereKey($reserva->id_reserva)->lockForUpdate()->firstOrFail();
            $motivo = $this->motivoDeRechazo($reserva);

            if ($motivo !== null) {
                throw ValidationException::withMessages(['cobro' => $motivo]);
            }

            $reserva->fill($this->datosFiscales->atributos($fiscal));
            $reserva->estado_cobro = 'EnCurso';

            $vigente = $reserva->transacciones()->enCurso()->latest('id_transaccion')->first();

            if ($vigente !== null) {
                $reserva->save();

                return $vigente;
            }

            $reserva->transacciones()->where('estado', TransaccionPago::INICIADA)->update([
                'estado' => TransaccionPago::ABANDONADA,
                'resuelta_en' => now(),
            ]);

            $minutos = (int) config('pagos.minutos_para_pagar');
            $expira = now()->addMinutes($minutos);

            if ($reserva->fecha_expiracion !== null) {
                // Los asientos se retienen mientras se paga, pero reintentar no alarga el plazo sin fin.
                $expira = $expira->min($reserva->created_at->addMinutes(Reserva::MINUTOS_EXPIRACION + $minutos));
                $reserva->fecha_expiracion = $reserva->fecha_expiracion->max($expira);
            }

            $reserva->save();

            return $reserva->transacciones()->create([
                'pasarela' => $this->pasarela->nombre(),
                'referencia' => TransaccionPago::generarReferencia(),
                'monto' => number_format($reserva->saldoPendiente(), 2, '.', ''),
                'expira_en' => $expira,
            ]);
        });
    }

    /**
     * Por qué no puede cobrarse la orden, o null cuando sí puede.
     */
    public function motivoDeRechazo(Reserva $reserva): ?string
    {
        return match (true) {
            ! $this->pasarela->disponible() => 'El pago en línea no está disponible. Paga en la taquilla.',
            $reserva->estado_reserva === 'Confirmada' => 'Esta orden ya está pagada.',
            $reserva->estado_reserva === 'Cancelada',
            $reserva->haExpirado() => 'El plazo para pagar esta orden terminó. Elige tus asientos de nuevo.',
            $reserva->viaje->fecha_hora_salida->isPast(),
            in_array($reserva->viaje->estado_viaje, ['Cancelado', 'Suspendido'], true) => 'Este viaje ya no admite pagos.',
            $reserva->pagos()->where('estado_pago', 'Pendiente')->exists() => 'Ya hay un pago por verificar en la taquilla para esta orden.',
            $reserva->saldoPendiente() <= 0 => 'Esta orden no tiene saldo por pagar.',
            default => null,
        };
    }
}
