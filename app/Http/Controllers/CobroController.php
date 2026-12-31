<?php

namespace App\Http\Controllers;

use App\Actions\Facturacion\DatosFiscales;
use App\Actions\Pagos\IniciarCobro;
use App\Actions\Pagos\Pasarela;
use App\Models\BitacoraAuditoria;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inicia el pago en línea de una orden, con los datos con los que se facturará.
 */
class CobroController extends Controller
{
    public function __construct(
        protected IniciarCobro $iniciarCobro,
        protected DatosFiscales $datosFiscales,
        protected Pasarela $pasarela,
    ) {}

    /**
     * Pago de una orden con cuenta: solo la paga quien la hizo.
     */
    public function store(Request $request, Reserva $reserva): JsonResponse|Response
    {
        abort_unless($reserva->id_usuario === $request->user()->id_usuario, 403);

        return $this->iniciar($request, $reserva);
    }

    /**
     * Pago de una orden sin cuenta, desde su enlace firmado.
     */
    public function storeInvitado(Request $request, Reserva $reserva): JsonResponse|Response
    {
        abort_unless($reserva->id_usuario === null, 404);

        return $this->iniciar($request, $reserva);
    }

    protected function iniciar(Request $request, Reserva $reserva): JsonResponse|Response
    {
        $tipo = $request->input('fiscal.tipo_identificacion');
        $datos = $request->validate($this->datosFiscales->reglas(is_string($tipo) ? $tipo : null, $reserva->monto_total));

        $transaccion = ($this->iniciarCobro)($reserva, $datos['fiscal']);

        BitacoraAuditoria::registrar('Cobrar', $transaccion, valoresNuevos: $transaccion->only(['referencia', 'monto']));

        $url = $this->pasarela->urlDePago($transaccion);

        if ($request->expectsJson()) {
            return response()->json([
                'referencia' => $transaccion->referencia,
                'monto' => $transaccion->monto,
                'expira_en' => $transaccion->expira_en->toIso8601String(),
                'url_pago' => $url,
            ], 201);
        }

        // La pasarela puede estar en otro dominio: el navegador debe salir de la aplicación.
        return Inertia::location($url);
    }
}
