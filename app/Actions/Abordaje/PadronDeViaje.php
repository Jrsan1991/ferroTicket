<?php

namespace App\Actions\Abordaje;

use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\RegistroAbordaje;
use App\Models\Viaje;

/**
 * El padrón de una salida: lo mínimo que el escáner necesita para validar sin conexión.
 *
 * No lleva la clave de los QR ni documentos completos. De cada boleto va la huella de su
 * QR, así que uno alterado o falsificado no coincide con ninguno.
 */
class PadronDeViaje
{
    public const VERSION = 1;

    /**
     * @return array{contenido: string, firma: string, clave_publica: array{kty: string, crv: string, x: string, y: string}}
     */
    public function __invoke(Viaje $viaje): array
    {
        $viaje->loadMissing('ruta');

        $abordados = RegistroAbordaje::where('id_viaje', $viaje->id_viaje)->get()->keyBy('id_boleto');

        $boletos = Boleto::with(['pasajero', 'asiento.vagon'])
            ->where('id_viaje', $viaje->id_viaje)
            ->whereIn('estado_boleto', ['Emitido', 'Usado'])
            ->orderBy('id_boleto')
            ->get()
            ->map(function (Boleto $boleto) use ($abordados): array {
                $qr = FirmaBoleto::contenidoQr($boleto);

                return [
                    'codigo' => $boleto->codigo_boleto,
                    'huella' => $qr === null ? null : hash('sha256', $qr),
                    'pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
                    'documento' => $boleto->pasajero->documentoOculto(),
                    'asiento' => $boleto->asiento === null ? null : "Vagón {$boleto->asiento->vagon->numero}, asiento {$boleto->asiento->numero}",
                    'estado' => $boleto->estado_boleto,
                    'abordado_en' => $abordados->get($boleto->id_boleto)?->fecha_hora_abordaje->toIso8601String(),
                ];
            })
            ->all();

        $contenido = json_encode([
            'version' => self::VERSION,
            'generado_en' => now()->toIso8601String(),
            'zona_horaria' => config('ferrocarril.zona_horaria'),
            'viaje' => [
                'id_viaje' => $viaje->id_viaje,
                'ruta' => $viaje->ruta->nombre,
                'origen' => $viaje->ruta->estacion_origen,
                'destino' => $viaje->ruta->estacion_destino,
                'salida' => $viaje->fecha_hora_salida->toIso8601String(),
                'estado' => $viaje->estado_viaje,
            ],
            'boletos' => $boletos,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'contenido' => $contenido,
            'firma' => FirmaPadron::firmar($contenido),
            'clave_publica' => FirmaPadron::clavePublica(),
        ];
    }
}
