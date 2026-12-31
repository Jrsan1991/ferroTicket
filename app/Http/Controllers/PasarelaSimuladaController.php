<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\Pasarela;
use App\Actions\Pagos\PasarelaSimulada;
use App\Actions\Pagos\ProcesarNotificacionPago;
use App\Models\TransaccionPago;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * La página de cobro del entorno de pruebas. Hace el papel de la pasarela: no pide ninguna
 * tarjeta y avisa el resultado con una notificación firmada, como haría una real.
 */
class PasarelaSimuladaController extends Controller
{
    public function show(Request $request, TransaccionPago $transaccion, Pasarela $pasarela): InertiaResponse
    {
        $this->exigirEntornoDePruebas($pasarela);

        return Inertia::render('pasarela/Show', [
            'cobro' => [
                'referencia' => $transaccion->referencia,
                'monto' => $transaccion->monto,
                'estado' => $transaccion->estado,
                'vigente' => $this->puedeCompletarse($transaccion),
                'segundos' => max(0, $transaccion->expira_en->getTimestamp() - now()->getTimestamp()),
            ],
            'comercio' => config('facturacion.emisor.nombre_comercial'),
            'urlResultado' => $request->fullUrl(),
            'urlVolver' => $this->urlDeLaOrden($transaccion),
        ]);
    }

    public function store(
        Request $request,
        TransaccionPago $transaccion,
        Pasarela $pasarela,
        ProcesarNotificacionPago $procesar,
    ): RedirectResponse {
        $this->exigirEntornoDePruebas($pasarela);

        $datos = $request->validate([
            'resultado' => ['required', Rule::in([TransaccionPago::APROBADA, TransaccionPago::RECHAZADA, TransaccionPago::ABANDONADA])],
        ]);

        if (! $this->puedeCompletarse($transaccion)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este cobro ya no está disponible.']);

            return redirect()->to($this->urlDeLaOrden($transaccion));
        }

        /** @var PasarelaSimulada $pasarela */
        ['cuerpo' => $cuerpo, 'cabeceras' => $cabeceras] = $pasarela->firmar($transaccion, $datos['resultado']);
        $aviso = Request::create(route('webhooks.pagos'), 'POST', content: $cuerpo);
        $aviso->headers->add($cabeceras);

        $procesar($pasarela->leerNotificacion($aviso));

        Inertia::flash('toast', match ($datos['resultado']) {
            TransaccionPago::APROBADA => ['type' => 'success', 'message' => 'Pago aprobado.'],
            TransaccionPago::RECHAZADA => ['type' => 'error', 'message' => 'El banco rechazó el pago.'],
            default => ['type' => 'info', 'message' => 'Cancelaste el pago. Tu orden sigue reservada mientras esté vigente.'],
        });

        return redirect()->to($this->urlDeLaOrden($transaccion));
    }

    protected function exigirEntornoDePruebas(Pasarela $pasarela): void
    {
        abort_unless($pasarela instanceof PasarelaSimulada && $pasarela->disponible(), 404);
    }

    protected function puedeCompletarse(TransaccionPago $transaccion): bool
    {
        return $transaccion->estado === TransaccionPago::INICIADA && $transaccion->expira_en->isFuture();
    }

    protected function urlDeLaOrden(TransaccionPago $transaccion): string
    {
        $reserva = $transaccion->reserva;

        return $reserva->id_usuario === null ? $reserva->urlInvitado() : route('reservas.show', $reserva);
    }
}
