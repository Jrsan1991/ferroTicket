<?php

namespace App\Actions\Abordaje;

use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\RegistroAbordaje;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Embarca un boleto, o lo rechaza, y deja constancia de la lectura.
 *
 * La usan el control en línea y la sincronización de lo leído sin conexión, así que las
 * dos aplican las mismas reglas. Reenviar una lectura con el mismo identificador devuelve
 * lo que ya se había anotado.
 */
class AbordarBoleto
{
    /**
     * @param  int|null  $idViaje  La salida que se está embarcando; rechaza boletos de otra.
     * @param  CarbonInterface|null  $momento  Cuándo se leyó, si fue antes de ahora.
     */
    public function __invoke(
        Boleto $boleto,
        Usuario $validador,
        string $estacion,
        ?string $observacion = null,
        ?int $idViaje = null,
        ?CarbonInterface $momento = null,
        string $origen = RegistroAbordaje::EN_LINEA,
        ?string $idDispositivo = null,
        ?string $idLocal = null,
    ): ValidacionAbordaje {
        // El reloj del dispositivo no puede adelantar un abordaje.
        $momento = $momento === null || $momento->isFuture() ? now() : $momento;

        $validacion = DB::transaction(function () use ($boleto, $validador, $estacion, $observacion, $idViaje, $momento, $origen, $idDispositivo, $idLocal): ValidacionAbordaje {
            $boleto = Boleto::with('viaje')->whereKey($boleto->id_boleto)->lockForUpdate()->firstOrFail();

            if ($idLocal !== null) {
                $anotada = ValidacionAbordaje::where('id_local', $idLocal)->first();

                if ($anotada !== null) {
                    return $anotada;
                }
            }

            $rechazo = $this->rechazo($boleto, $momento, $idViaje);

            // La condición deja que solo una de dos lecturas simultáneas lo marque.
            if ($rechazo === null && Boleto::whereKey($boleto->id_boleto)->where('estado_boleto', 'Emitido')->update(['estado_boleto' => 'Usado']) !== 1) {
                $rechazo = 'El boleto está en estado Usado.';
            }

            if ($rechazo === null) {
                RegistroAbordaje::create([
                    'id_boleto' => $boleto->id_boleto,
                    'id_viaje' => $boleto->id_viaje,
                    'id_usuario' => $validador->id_usuario,
                    'estacion' => $estacion,
                    'fecha_hora_abordaje' => $momento,
                    'origen' => $origen,
                    'id_dispositivo' => $idDispositivo,
                    'sincronizado_en' => $origen === RegistroAbordaje::SIN_CONEXION ? now() : null,
                ]);
            }

            return $boleto->validaciones()->create([
                'id_usuario' => $validador->id_usuario,
                'estacion' => $estacion,
                'resultado' => $rechazo === null ? 'Aprobado' : 'Rechazado',
                'observacion' => $rechazo ?? $observacion,
                'fecha_hora_validacion' => $momento,
                'id_local' => $idLocal,
                'origen' => $origen,
                'id_dispositivo' => $idDispositivo,
            ]);
        });

        if ($validacion->wasRecentlyCreated) {
            BitacoraAuditoria::registrar('Validar', $validacion, valoresNuevos: $validacion->toArray());

            if ($validacion->resultado === 'Rechazado') {
                app(DetectorAnomalias::class)->abordajeRechazado($validacion);
            }
        }

        return $validacion;
    }

    /**
     * Por qué el boleto no puede abordar, o null cuando sí puede.
     */
    protected function rechazo(Boleto $boleto, CarbonInterface $momento, ?int $idViaje): ?string
    {
        $viaje = $boleto->viaje;
        // Las fechas se guardan en UTC: el día que cuenta es el de Ecuador.
        $zona = config('ferrocarril.zona_horaria');
        $salida = $viaje->fecha_hora_salida->copy()->setTimezone($zona);

        return match (true) {
            ! $boleto->estaVigente() => "El boleto está en estado {$boleto->estado_boleto}.",
            $viaje->estado_viaje === 'Cancelado' => 'El viaje fue cancelado.',
            $viaje->estado_viaje === 'Suspendido' => 'El viaje está suspendido.',
            $idViaje !== null && $idViaje !== $viaje->id_viaje => "El boleto es de otro horario: {$salida->format('Y-m-d H:i')}.",
            ! $salida->isSameDay($momento->copy()->setTimezone($zona)) => "El boleto corresponde al viaje del {$salida->format('Y-m-d H:i')}.",
            default => null,
        };
    }
}
