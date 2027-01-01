<?php

namespace App\Actions\Boletos;

use App\Actions\Avisos\DespacharAvisos;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\CambioBoleto;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cambia un boleto a otra salida de la misma ruta.
 *
 * El anterior queda "Reprogramado" y sin validez, su asiento vuelve a la venta y se emite
 * uno nuevo con su propio QR. Ocurre todo o nada, así que un pasajero nunca tiene dos
 * boletos vigentes. No mueve dinero: solo se admite una salida con la misma tarifa, salvo
 * que la original se haya cancelado o suspendido.
 */
class ReprogramarBoleto
{
    public function __construct(protected DespacharAvisos $avisos) {}

    /**
     * @param  int|null  $idAsiento  Asiento elegido en la nueva salida; sin él, el primero libre.
     *
     * @throws ValidationException
     */
    public function __invoke(
        Boleto $boleto,
        Viaje $destino,
        string $motivo,
        Usuario $operador,
        ?int $idAsiento = null,
    ): Boleto {
        return DB::transaction(function () use ($boleto, $destino, $motivo, $operador, $idAsiento): Boleto {
            $anterior = Boleto::with(['reserva', 'pasajero', 'viaje'])
                ->whereKey($boleto->id_boleto)
                ->lockForUpdate()
                ->firstOrFail();
            $destino = Viaje::with('ruta')->whereKey($destino->id_viaje)->lockForUpdate()->firstOrFail();

            if (($rechazo = $this->rechazoDelBoleto($anterior)) !== null) {
                throw ValidationException::withMessages(['boleto' => $rechazo]);
            }

            if (($rechazo = $this->rechazoDeDestino($anterior, $destino)) !== null) {
                throw ValidationException::withMessages(['id_viaje' => $rechazo]);
            }

            // Deja de valer antes de que exista el reemplazo: la base no admite dos vigentes.
            // La condición hace que solo una de dos peticiones simultáneas lo consiga.
            $retirados = Boleto::whereKey($anterior->id_boleto)
                ->where('estado_boleto', 'Emitido')
                ->update(['estado_boleto' => 'Reprogramado']);

            if ($retirados !== 1) {
                throw ValidationException::withMessages(['boleto' => 'El boleto cambió mientras se procesaba.']);
            }

            $nuevo = $anterior->replicate(['uuid', 'firma', 'codigo_boleto', 'estado_boleto', 'fecha_emision', 'id_viaje']);
            $nuevo->unsetRelations();
            $nuevo->fill([
                'codigo_boleto' => Boleto::generarCodigo(),
                'estado_boleto' => 'Emitido',
                'fecha_emision' => now(),
                'id_viaje' => $destino->id_viaje,
            ])->save();

            $destino->asignarAsientos([$nuevo], $idAsiento === null ? null : [$idAsiento]);

            // El historial se anota mientras el anterior todavía tiene su asiento.
            CambioBoleto::registrar($anterior, CambioBoleto::REPROGRAMACION, $motivo, $operador->id_usuario, $nuevo);

            Viaje::whereKey($anterior->id_viaje)->lockForUpdate()->firstOrFail()
                ->liberarAsientos([$anterior->id_boleto]);

            BitacoraAuditoria::registrar(
                'Reprogramar',
                $nuevo,
                ['id_boleto' => $anterior->id_boleto, 'id_viaje' => $anterior->id_viaje],
                ['id_boleto' => $nuevo->id_boleto, 'id_viaje' => $nuevo->id_viaje, 'motivo' => $motivo],
            );

            $this->avisos->cambio($nuevo, $motivo);

            return $nuevo;
        });
    }

    /**
     * Por qué este boleto no puede cambiar de fecha, o null cuando sí puede.
     */
    public function rechazoDelBoleto(Boleto $boleto): ?string
    {
        return match (true) {
            $boleto->estado_boleto !== 'Emitido' => "Solo se cambia de fecha un boleto emitido y sin usar; este está {$boleto->estado_boleto}.",
            $boleto->reserva->estado_reserva !== 'Confirmada' => 'La orden de este boleto no está confirmada.',
            ! $this->esContingencia($boleto) && $boleto->viaje->fecha_hora_salida->isPast() => 'La salida de este boleto ya partió.',
            default => null,
        };
    }

    /**
     * Por qué el boleto no puede pasar a esa salida, o null cuando sí puede.
     */
    public function rechazoDeDestino(Boleto $boleto, Viaje $destino): ?string
    {
        if ($destino->id_viaje === $boleto->id_viaje) {
            return 'Elige una salida distinta a la actual.';
        }

        if ($destino->id_ruta !== $boleto->viaje->id_ruta) {
            return 'La nueva salida debe ser de la misma ruta.';
        }

        if (! $destino->aceptaReservas()) {
            return 'Esa salida ya no admite pasajeros.';
        }

        return $this->esContingencia($boleto) ? null : $this->rechazoPorTarifa($boleto, $destino);
    }

    /**
     * Si la salida original no se va a realizar, el cambio es sin condiciones de tarifa.
     */
    protected function esContingencia(Boleto $boleto): bool
    {
        return in_array($boleto->viaje->estado_viaje, ['Cancelado', 'Suspendido'], true);
    }

    protected function rechazoPorTarifa(Boleto $boleto, Viaje $destino): ?string
    {
        $categoria = $boleto->pasajero->tipo_pasajero;
        $nueva = Tarifa::cotizar($destino->id_ruta, $categoria, $destino->fecha_hora_salida);

        if ($nueva === null) {
            return 'No hay tarifa vigente para la categoría del pasajero en esa salida.';
        }

        // Se compara lista contra lista, para que un descuento de la orden no impida el cambio.
        $actual = Tarifa::cotizar($boleto->viaje->id_ruta, $categoria, $boleto->viaje->fecha_hora_salida)['precio']
            ?? $boleto->precio;

        return Tarifa::aCentesimas($nueva['precio']) === Tarifa::aCentesimas($actual)
            ? null
            : "La tarifa de esa salida es distinta (USD {$nueva['precio']} en lugar de USD {$actual}). Anula este boleto y vende uno nuevo.";
    }
}
