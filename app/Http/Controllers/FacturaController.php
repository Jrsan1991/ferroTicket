<?php

namespace App\Http\Controllers;

use App\Actions\Facturacion\AutorizarFactura;
use App\Actions\Facturacion\RidePdf;
use App\Models\BitacoraAuditoria;
use App\Models\FacturaElectronica;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Descarga del XML y el RIDE de una factura autorizada, y reenvío de las pendientes.
 */
class FacturaController extends Controller
{
    /**
     * Para quien compró con cuenta y para el personal financiero.
     */
    public function show(Request $request, Reserva $reserva, string $formato, RidePdf $ride): Response
    {
        $usuario = $request->user();
        abort_unless($reserva->id_usuario === $usuario->id_usuario || $usuario->tienePermiso('pagos.ver'), 403);

        return $this->descargar($reserva, $formato, $ride);
    }

    /**
     * Para quien compró sin cuenta, desde su enlace firmado.
     */
    public function invitado(Reserva $reserva, string $formato, RidePdf $ride): Response
    {
        abort_unless($reserva->id_usuario === null, 404);

        return $this->descargar($reserva, $formato, $ride);
    }

    public function reintentar(
        Request $request,
        FacturaElectronica $factura,
        AutorizarFactura $autorizarFactura,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('reintentar', $factura);

        $factura = $autorizarFactura($factura, forzar: true);

        BitacoraAuditoria::registrar('Reenviar', $factura, valoresNuevos: $factura->only(['estado', 'intentos']));

        if ($request->expectsJson()) {
            return response()->json($factura);
        }

        Inertia::flash('toast', $factura->estado === FacturaElectronica::AUTORIZADA
            ? ['type' => 'success', 'message' => "La factura {$factura->numero()} fue autorizada."]
            : ['type' => 'error', 'message' => $factura->mensaje ?? "La factura quedó en estado {$factura->estado}."]);

        return back();
    }

    protected function descargar(Reserva $reserva, string $formato, RidePdf $ride): Response
    {
        $factura = $reserva->factura;
        abort_unless($factura !== null && $factura->estado === FacturaElectronica::AUTORIZADA, 404);

        [$contenido, $tipo, $nombre] = $formato === 'xml'
            ? [$factura->xml, 'application/xml; charset=UTF-8', "{$factura->clave_acceso}.xml"]
            : [$ride($factura), 'application/pdf', "RIDE-{$factura->numero()}.pdf"];

        return response($contenido, 200, [
            'Content-Type' => $tipo,
            'Content-Disposition' => "attachment; filename=\"{$nombre}\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
