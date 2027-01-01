<?php

namespace App\Actions\Incidencias;

use App\Actions\Avisos\DespacharAvisos;
use App\Models\Boleto;
use App\Models\IncidenciaOperativa;
use App\Models\Notificacion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aplica una contingencia a su viaje: identifica los boletos afectados y avisa a sus
 * titulares por correo y, si tienen cuenta, dentro del sistema. Las órdenes sin correo,
 * frecuentes en taquilla, se cuentan aparte para que alguien las contacte.
 */
class RegistrarContingencia
{
    public function __construct(protected DespacharAvisos $avisos) {}

    /**
     * @return array{boletos: int, ordenes: int, sin_correo: int}
     */
    public function __invoke(IncidenciaOperativa $incidencia): array
    {
        return DB::transaction(function () use ($incidencia): array {
            $viaje = $incidencia->viaje()->lockForUpdate()->firstOrFail();

            if ($incidencia->tipo_contingencia === 'Cancelacion' && $viaje->estado_viaje !== 'Cancelado') {
                $viaje->update(['estado_viaje' => 'Cancelado']);
            }

            $boletos = Boleto::with('reserva.usuario')
                ->where('id_viaje', $viaje->id_viaje)
                ->whereIn('estado_boleto', ['Emitido', 'Usado'])
                ->orderBy('id_boleto')
                ->get();

            $incidencia->boletosAfectados()->syncWithoutDetaching($boletos->modelKeys());

            $porOrden = $boletos->groupBy('id_reserva');
            $conCorreo = $porOrden->filter(fn (Collection $deLaOrden): bool => $this->avisar($incidencia, $deLaOrden))->count();

            return ['boletos' => $boletos->count(), 'ordenes' => $porOrden->count(), 'sin_correo' => $porOrden->count() - $conCorreo];
        });
    }

    /**
     * @param  Collection<int, Boleto>  $boletos  Los de una misma orden.
     * @return bool Si la orden tenía correo.
     */
    protected function avisar(IncidenciaOperativa $incidencia, Collection $boletos): bool
    {
        $reserva = $boletos->firstOrFail()->reserva;

        $conCorreo = $this->avisos->alerta($reserva, $incidencia, array_values($boletos->modelKeys()));

        if ($reserva->usuario !== null) {
            $mensaje = match ($incidencia->tipo_contingencia) {
                'Cancelacion' => "El viaje de tu orden {$reserva->codigo_reserva} fue cancelado. Puedes cambiar de fecha sin costo o pedir la devolución en boletería.",
                'Retraso' => "El viaje de tu orden {$reserva->codigo_reserva} saldrá con unos {$incidencia->minutos_retraso} minutos de retraso.",
                default => "Hay una novedad en el viaje de tu orden {$reserva->codigo_reserva}: {$incidencia->descripcion}",
            };

            Notificacion::enviar($reserva->usuario, 'Aviso sobre tu viaje', $mensaje, 'Incidencia');
        }

        return $conCorreo;
    }
}
