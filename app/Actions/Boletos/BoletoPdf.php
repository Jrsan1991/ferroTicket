<?php

namespace App\Actions\Boletos;

use App\Actions\Documentos\DocumentoPdf;
use App\Models\Boleto;
use App\Models\Tarifa;

/**
 * El boleto institucional en PDF: viaje, pasajero, asiento, identificador y código QR.
 */
class BoletoPdf
{
    protected const VERDE = [6, 95, 70];

    protected const BLANCO = [255, 255, 255];

    protected const GRIS = [110, 110, 110];

    public function __invoke(Boleto $boleto): string
    {
        $boleto->loadMissing(['pasajero', 'asiento.vagon', 'reserva.viaje.ruta']);
        $viaje = $boleto->reserva->viaje;
        $salida = $viaje->fecha_hora_salida->setTimezone(config('ferrocarril.zona_horaria'));

        $pdf = new DocumentoPdf;

        $pdf->rectangulo(40, 40, 515, 70, self::VERDE);
        $pdf->texto(58, 72, 'Tren de la Libertad', 22, true, self::BLANCO);
        $pdf->texto(58, 94, 'Boleto electrónico', 12, false, self::BLANCO);
        $pdf->texto(410, 82, mb_strtoupper($this->estado($boleto)), 13, true, self::BLANCO);

        $y = 145;

        foreach ([
            'Pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
            'Documento' => $boleto->pasajero->identificacion,
            'Categoría' => Tarifa::etiquetaTipo($boleto->pasajero->tipo_pasajero),
            'Ruta' => $viaje->ruta->nombre,
            'Trayecto' => "{$viaje->ruta->estacion_origen} - {$viaje->ruta->estacion_destino}",
            'Salida' => $salida->format('d/m/Y H:i'),
            'Vagón y asiento' => $boleto->asiento === null
                ? 'Sin asiento asignado'
                : "Vagón {$boleto->asiento->vagon->numero}, asiento {$boleto->asiento->numero}",
            'Precio' => "USD {$boleto->precio}",
            'Orden' => $boleto->reserva->codigo_reserva,
        ] as $etiqueta => $valor) {
            $pdf->texto(58, $y, $etiqueta, 9, false, self::GRIS);
            $pdf->texto(58, $y + 16, mb_strimwidth((string) $valor, 0, 44, '...'), 13, true);
            $y += 42;
        }

        $this->dibujarQr($pdf, $boleto, 330, 140, 225);

        $pdf->rectangulo(40, 545, 515, 1, self::GRIS);
        $pdf->texto(58, 566, 'Código del boleto', 9, false, self::GRIS);
        $pdf->texto(58, 582, $boleto->codigo_boleto, 12, true);
        $pdf->texto(58, 604, 'Identificador único (UUID)', 9, false, self::GRIS);
        $pdf->texto(58, 620, (string) $boleto->uuid, 12, true);
        $pdf->texto(58, 652, 'Presenta este código al abordar, en pantalla o impreso. El boleto es personal y', 9, false, self::GRIS);
        $pdf->texto(58, 665, 'cualquier alteración del código QR lo invalida.', 9, false, self::GRIS);

        return $pdf->salida();
    }

    protected function dibujarQr(DocumentoPdf $pdf, Boleto $boleto, float $x, float $y, float $lado): void
    {
        // Un boleto anulado o reemplazado no debe poder presentarse, ni siquiera impreso.
        $sinValidez = in_array($boleto->estado_boleto, ['Anulado', 'Reprogramado'], true);
        $contenido = $sinValidez ? null : FirmaBoleto::contenidoQr($boleto);

        if ($contenido === null) {
            $pdf->texto($x + 20, $y + $lado / 2, $sinValidez ? 'Sin validez para abordar.' : 'El código se genera al pagar.', 11, true);

            return;
        }

        $matriz = CodigoQr::matriz($contenido);
        $modulo = $lado / (count($matriz) + 2 * CodigoQr::MARGEN);
        $pdf->rectangulo($x, $y, $lado, $lado, self::BLANCO);

        foreach ($matriz as $fila => $columnas) {
            foreach ($columnas as $columna => $oscuro) {
                if ($oscuro) {
                    $pdf->rectangulo(
                        $x + ($columna + CodigoQr::MARGEN) * $modulo,
                        $y + ($fila + CodigoQr::MARGEN) * $modulo,
                        $modulo,
                        $modulo,
                    );
                }
            }
        }
    }

    protected function estado(Boleto $boleto): string
    {
        return match ($boleto->estado_boleto) {
            'Emitido' => 'Emitido',
            'Usado' => 'Ya utilizado',
            'Anulado' => 'Anulado',
            'Reprogramado' => 'Reprogramado',
            default => 'Sin pagar',
        };
    }
}
