<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\EstadoDeCompra;
use App\Actions\Reservas\ActualizarPasajeros;
use App\Actions\Reservas\DatosDeCompra;
use App\Actions\Reservas\LiberarVencidas;
use App\Models\BitacoraAuditoria;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Tarifa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * La orden de quien compró sin cuenta. Solo se llega con el enlace firmado que recibió.
 */
class OrdenController extends Controller
{
    /**
     * Muestra el resumen de la orden.
     */
    public function show(
        Request $request,
        Reserva $reserva,
        LiberarVencidas $liberarVencidas,
        EstadoDeCompra $estadoDeCompra,
    ): JsonResponse|InertiaResponse {
        abort_unless($reserva->id_usuario === null, 404);

        $liberarVencidas($reserva->id_viaje);
        $reserva->refresh()->load(['viaje.ruta', 'pasajeros.boleto.asiento.vagon', 'pagos']);

        if ($request->expectsJson()) {
            return response()->json($reserva);
        }

        $admiteCambios = $reserva->admiteCambios();

        return Inertia::render('ordenes/Show', [
            'orden' => [
                'codigo_reserva' => $reserva->codigo_reserva,
                'estado_reserva' => $reserva->estado_reserva,
                'segundos_para_pagar' => $reserva->estaPendiente() && $reserva->fecha_expiracion !== null
                    ? max(0, $reserva->fecha_expiracion->getTimestamp() - now()->getTimestamp())
                    : null,
                'nombre_contacto' => $reserva->nombre_contacto,
                'correo_contacto' => $reserva->correo_contacto,
                'subtotal' => $reserva->subtotal,
                'total_descuento' => $reserva->total_descuento,
                'porcentaje_impuesto' => $reserva->porcentaje_impuesto,
                'monto_impuesto' => $reserva->monto_impuesto,
                'monto_total' => $reserva->monto_total,
                'viaje' => [
                    'fecha_hora_salida' => $reserva->viaje->fecha_hora_salida->toIso8601String(),
                    'ruta' => $reserva->viaje->ruta->only(['nombre', 'estacion_origen', 'estacion_destino']),
                ],
                'pasajeros' => $reserva->pasajeros->map(fn (Pasajero $pasajero): array => [
                    'id_pasajero' => $pasajero->id_pasajero,
                    'tipo_documento' => $pasajero->tipo_documento,
                    'identificacion' => $pasajero->identificacion,
                    'nombre' => $pasajero->nombre,
                    'apellido' => $pasajero->apellido,
                    'fecha_nacimiento' => $pasajero->fecha_nacimiento?->toDateString(),
                    'tipo_pasajero' => $pasajero->tipo_pasajero,
                    'tiene_respaldo' => $pasajero->tiene_respaldo,
                    'precio' => $pasajero->boleto?->precio,
                    'porcentaje_descuento' => $pasajero->boleto?->porcentaje_descuento,
                    'codigo_boleto' => $pasajero->boleto?->estado_boleto === 'Emitido' ? $pasajero->boleto->codigo_boleto : null,
                    'vagon' => $pasajero->boleto?->asiento?->vagon?->numero,
                    'asiento' => $pasajero->boleto?->asiento?->numero,
                ])->all(),
            ],
            'puedeCorregir' => $admiteCambios,
            'compra' => $estadoDeCompra($reserva, invitado: true),
            'enlaces' => [
                'actualizar' => $reserva->urlInvitado('ordenes.update'),
                'cancelar' => $reserva->urlInvitado('ordenes.destroy'),
            ],
            'tarifas' => Tarifa::categoriasALaVenta($reserva->viaje->id_ruta, $reserva->viaje->fecha_hora_salida),
            'categoriasConRespaldo' => config('ferrocarril.categorias_con_respaldo'),
        ]);
    }

    /**
     * Corrige o quita pasajeros antes de pagar.
     */
    public function update(
        Request $request,
        Reserva $reserva,
        ActualizarPasajeros $actualizarPasajeros,
        DatosDeCompra $datosDeCompra,
    ): JsonResponse|RedirectResponse {
        abort_unless($reserva->id_usuario === null, 404);

        $datos = $request->validate($datosDeCompra->reglasEdicion($reserva->cantidad_pasajeros));
        $anterior = $reserva->only(['cantidad_pasajeros', 'monto_total']);
        $reserva = $actualizarPasajeros($reserva, $datos['pasajeros']);

        BitacoraAuditoria::registrar('Actualizar', $reserva, $anterior, $reserva->only(['cantidad_pasajeros', 'monto_total']));

        if ($request->expectsJson()) {
            return response()->json($reserva->load('pasajeros'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La orden fue actualizada. Total: \${$reserva->monto_total}."]);

        return back();
    }

    /**
     * Cancela una orden sin pagos y devuelve sus asientos a la venta.
     */
    public function destroy(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        abort_unless($reserva->id_usuario === null, 404);

        if (! $reserva->admiteCambios()) {
            $mensaje = $reserva->estaPendiente() && $reserva->tieneCobroEnCurso()
                ? 'Hay un pago en curso. Termínalo o cancélalo en la página de pago.'
                : 'Esta orden ya no se puede cancelar en línea. Acércate a la taquilla.';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

            return back();
        }

        $anterior = $reserva->estado_reserva;
        $reserva->cancelar();

        BitacoraAuditoria::registrar('Cancelar', $reserva, ['estado_reserva' => $anterior], ['estado_reserva' => 'Cancelada']);

        if ($request->expectsJson()) {
            return response()->json($reserva);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La orden {$reserva->codigo_reserva} fue cancelada."]);

        return back();
    }
}
