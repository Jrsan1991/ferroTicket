<?php

namespace App\Actions\Incidencias;

use App\Actions\Boletos\AnularBoleto;
use App\Models\Boleto;
use App\Models\IncidenciaOperativa;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * La devolución a una orden afectada por una cancelación: anula sus boletos de ese viaje y
 * pide el reembolso de su parte, que finanzas autoriza como cualquier otro.
 */
class ReembolsarAfectados
{
    public function __construct(protected AnularBoleto $anular) {}

    /**
     * @return array<int, Reembolso> Las devoluciones pedidas, vacío si no quedaba saldo.
     *
     * @throws ValidationException
     */
    public function __invoke(IncidenciaOperativa $incidencia, Reserva $reserva, Usuario $operador): array
    {
        return DB::transaction(function () use ($incidencia, $reserva, $operador): array {
            $reserva = Reserva::whereKey($reserva->id_reserva)->lockForUpdate()->firstOrFail();

            $boletos = $incidencia->boletosAfectados()
                ->where('boletos.id_reserva', $reserva->id_reserva)
                // Los que ya cambiaron de fecha, o se usaron, no se devuelven.
                ->where('boletos.id_viaje', $incidencia->id_viaje)
                ->where('estado_boleto', 'Emitido')
                ->get();

            if ($boletos->isEmpty()) {
                throw ValidationException::withMessages([
                    'id_reserva' => 'No quedan boletos de esta orden por devolver.',
                ]);
            }

            // La parte de la orden que corresponde a esos boletos, con sus impuestos.
            $todos = (float) Boleto::where('id_reserva', $reserva->id_reserva)
                ->where('estado_boleto', '!=', 'Reprogramado')
                ->sum('precio');
            $parte = $todos > 0 ? (float) $boletos->sum('precio') / $todos : 0.0;
            $monto = min(round((float) $reserva->monto_total * $parte, 2), $reserva->montoReembolsable());

            $motivo = mb_substr("Cancelación del viaje: {$incidencia->descripcion}", 0, 200);
            $boletos->each(fn (Boleto $boleto) => ($this->anular)($boleto, $motivo, $operador));

            return $monto > 0 ? Reembolso::solicitar($reserva, $motivo, $monto, $operador->id_usuario) : [];
        });
    }
}
