<?php

namespace App\Actions\Reservas;

use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Viaje;
use Illuminate\Support\Facades\DB;

/**
 * Devuelve a la venta lo que nadie pagó a tiempo.
 *
 * Lo ejecuta el programador cada minuto y, además, cada operación de compra antes de
 * contar asientos, para no depender de que el programador esté en marcha.
 */
class LiberarVencidas
{
    /**
     * Borra las retenciones vencidas y cancela las reservas pendientes sin ningún pago.
     *
     * @param  int|null  $idViaje  Limita la limpieza a un viaje.
     * @return array{reservas: int, retenciones: int}
     */
    public function __invoke(?int $idViaje = null): array
    {
        // Se consulta antes de borrar: la búsqueda pública no debe bloquear a quien está comprando.
        $vencidas = ReservaTemporal::query()
            ->when($idViaje !== null, fn ($query) => $query->where('id_viaje', $idViaje))
            ->where('expira_en', '<=', now());

        $retenciones = $vencidas->exists() ? (int) $vencidas->delete() : 0;

        $ids = Reserva::query()
            ->vencidas()
            ->when($idViaje !== null, fn ($query) => $query->where('id_viaje', $idViaje))
            ->pluck('id_reserva');

        $reservas = 0;

        foreach ($ids as $id) {
            $reservas += DB::transaction(function () use ($id): int {
                // Se vuelve a comprobar bajo bloqueo: pudo pagarse entretanto.
                $reserva = Reserva::query()->vencidas()->whereKey($id)->lockForUpdate()->first();

                if ($reserva === null) {
                    return 0;
                }

                Viaje::whereKey($reserva->id_viaje)->lockForUpdate()->firstOrFail();
                $reserva->cancelar('Vencida');
                $reserva->notificarTitular(
                    'Reserva vencida',
                    "Tu reserva {$reserva->codigo_reserva} venció sin pago y sus asientos volvieron a la venta.",
                );

                return 1;
            });
        }

        return ['reservas' => $reservas, 'retenciones' => $retenciones];
    }
}
