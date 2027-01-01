<?php

namespace App\Actions\Abordaje;

use App\Actions\Boletos\FirmaBoleto;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\Boleto;
use App\Models\RegistroAbordaje;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Reconcilia lo que el escáner leyó sin conexión.
 *
 * Cada lectura se aplica por separado y en el orden en que ocurrió, y responde con su
 * resultado: el dispositivo solo la borra de su cola cuando recibe esa respuesta, así
 * que un corte a medias no pierde ni repite abordajes.
 */
class SincronizarAbordajes
{
    public function __construct(protected AbordarBoleto $abordar, protected DetectorAnomalias $detector) {}

    /**
     * @param  array<int, array{id_local: string, lectura: string, estacion: string, momento: string, id_viaje?: int|string|null}>  $lecturas
     * @return list<array{id_local: string, resultado: string, mensaje: string|null, codigo_boleto: string|null}>
     */
    public function __invoke(array $lecturas, Usuario $validador, string $idDispositivo): array
    {
        return array_values(collect($lecturas)
            ->sortBy(fn (array $lectura): int => CarbonImmutable::parse($lectura['momento'])->getTimestamp())
            ->map(fn (array $lectura): array => $this->aplicar($lectura, $validador, $idDispositivo))
            ->all());
    }

    /**
     * @param  array{id_local: string, lectura: string, estacion: string, momento: string, id_viaje?: int|string|null}  $lectura
     * @return array{id_local: string, resultado: string, mensaje: string|null, codigo_boleto: string|null}
     */
    protected function aplicar(array $lectura, Usuario $validador, string $idDispositivo): array
    {
        $respuesta = fn (string $resultado, ?string $mensaje, ?string $codigo): array => [
            'id_local' => $lectura['id_local'],
            'resultado' => $resultado,
            'mensaje' => $mensaje,
            'codigo_boleto' => $codigo,
        ];

        $anotada = ValidacionAbordaje::with('boleto')->where('id_local', $lectura['id_local'])->first();

        if ($anotada !== null) {
            return $respuesta('ya_sincronizado', $anotada->observacion, $anotada->boleto->codigo_boleto);
        }

        // El servidor vuelve a comprobar la firma: no confía en lo que decidió el dispositivo.
        $boleto = FirmaBoleto::esContenidoQr($lectura['lectura'])
            ? FirmaBoleto::verificar($lectura['lectura'])
            : Boleto::where('codigo_boleto', $lectura['lectura'])->first();

        if ($boleto === null) {
            Log::warning('Lectura sin boleto auténtico recibida al sincronizar abordajes.', [
                'id_usuario' => $validador->id_usuario,
                'id_dispositivo' => $idDispositivo,
            ]);
            $this->detector->qrFraudulento($validador->id_usuario, $idDispositivo);

            return $respuesta('rechazado', 'El código no corresponde a ningún boleto auténtico.', null);
        }

        $validacion = ($this->abordar)(
            $boleto,
            $validador,
            $lectura['estacion'],
            idViaje: isset($lectura['id_viaje']) ? (int) $lectura['id_viaje'] : null,
            momento: CarbonImmutable::parse($lectura['momento'])->utc(),
            origen: RegistroAbordaje::SIN_CONEXION,
            idDispositivo: $idDispositivo,
            idLocal: $lectura['id_local'],
        );

        if ($validacion->resultado === 'Aprobado') {
            return $respuesta('registrado', null, $boleto->codigo_boleto);
        }

        $abordaje = RegistroAbordaje::where('id_boleto', $boleto->id_boleto)->first();

        if ($abordaje === null) {
            return $respuesta('rechazado', $validacion->observacion, $boleto->codigo_boleto);
        }

        $hora = $abordaje->fecha_hora_abordaje->setTimezone(config('ferrocarril.zona_horaria'))->format('d/m/Y H:i');

        return $respuesta('duplicado', "Ya había abordado el {$hora} en {$abordaje->estacion}.", $boleto->codigo_boleto);
    }
}
