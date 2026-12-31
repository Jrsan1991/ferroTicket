<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\Pasarela;
use App\Actions\Pagos\ProcesarNotificacionPago;
use App\Exceptions\NotificacionNoValida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Aviso de la pasarela con el resultado de un cobro. Se autentica con su firma.
 */
class WebhookPagoController extends Controller
{
    public function __invoke(Request $request, Pasarela $pasarela, ProcesarNotificacionPago $procesar): JsonResponse
    {
        try {
            $transaccion = $procesar($pasarela->leerNotificacion($request));
        } catch (NotificacionNoValida $excepcion) {
            Log::warning('Notificación de pago rechazada: '.$excepcion->getMessage(), ['ip' => $request->ip()]);

            return response()->json(['mensaje' => $excepcion->getMessage()], 403);
        }

        return response()->json(['referencia' => $transaccion->referencia, 'estado' => $transaccion->estado]);
    }
}
