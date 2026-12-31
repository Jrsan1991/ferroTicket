<?php

namespace App\Http\Controllers;

use App\Actions\Boletos\BoletoPdf;
use App\Actions\Boletos\CodigoQr;
use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\Reserva;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * El boleto que se presenta al abordar: en la pantalla del teléfono o en PDF.
 */
class BoletoDigitalController extends Controller
{
    public function show(Boleto $boleto): InertiaResponse
    {
        Gate::authorize('view', $boleto);

        return $this->pantalla($boleto, route('boletos.pdf', $boleto), route('boletos.index'));
    }

    public function pdf(Boleto $boleto, BoletoPdf $boletoPdf): Response
    {
        Gate::authorize('view', $boleto);

        return $this->descarga($boleto, $boletoPdf);
    }

    /**
     * El boleto de quien compró sin cuenta, desde su enlace firmado.
     */
    public function invitado(Reserva $reserva, Boleto $boleto): InertiaResponse
    {
        abort_unless($reserva->id_usuario === null, 404);

        return $this->pantalla(
            $boleto,
            $reserva->urlInvitado('ordenes.boletos.pdf', ['boleto' => $boleto->uuid]),
            $reserva->urlInvitado(),
        );
    }

    public function pdfInvitado(Reserva $reserva, Boleto $boleto, BoletoPdf $boletoPdf): Response
    {
        abort_unless($reserva->id_usuario === null, 404);

        return $this->descarga($boleto, $boletoPdf);
    }

    protected function pantalla(Boleto $boleto, string $urlPdf, string $urlVolver): InertiaResponse
    {
        $boleto->load(['pasajero', 'asiento.vagon', 'reserva.viaje.ruta']);
        $viaje = $boleto->reserva->viaje;
        $contenido = $boleto->estaVigente() ? FirmaBoleto::contenidoQr($boleto) : null;

        return Inertia::render('boletos/Digital', [
            'boleto' => [
                'codigo_boleto' => $boleto->codigo_boleto,
                'uuid' => $boleto->uuid,
                'estado_boleto' => $boleto->estado_boleto,
                'vigencia' => $boleto->vigencia(),
                'pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
                'identificacion' => $boleto->pasajero->identificacion,
                'tipo_pasajero' => $boleto->pasajero->tipo_pasajero,
                'vagon' => $boleto->asiento?->vagon?->numero,
                'asiento' => $boleto->asiento?->numero,
                'viaje' => [
                    'ruta' => $viaje->ruta->nombre,
                    'origen' => $viaje->ruta->estacion_origen,
                    'destino' => $viaje->ruta->estacion_destino,
                    'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                ],
                'qr' => $contenido === null ? null : CodigoQr::svg($contenido),
            ],
            'urlPdf' => $urlPdf,
            'urlVolver' => $urlVolver,
        ]);
    }

    protected function descarga(Boleto $boleto, BoletoPdf $boletoPdf): Response
    {
        return response($boletoPdf($boleto), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"boleto-{$boleto->codigo_boleto}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
