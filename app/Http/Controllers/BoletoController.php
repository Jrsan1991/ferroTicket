<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BoletoController extends Controller
{
    /**
     * Muestra un listado de los boletos, del más reciente al más antiguo.
     *
     * Los usuarios sin el permiso boletos.ver solo obtienen los boletos de sus propias reservas.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Boleto::class);

        $usuario = $request->user();

        $boletos = Boleto::with(['pasajero', 'tarifa', 'reserva.viaje.ruta'])
            ->unless($usuario->tienePermiso('boletos.ver'), fn ($query) => $query
                ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
            ->latest()
            ->get();

        if ($request->expectsJson()) {
            return response()->json($boletos);
        }

        return Inertia::render('boletos/Index', [
            'boletos' => $boletos,
            'puedeAnular' => $usuario->tienePermiso('boletos.anular'),
            'puedeVerTodos' => $usuario->tienePermiso('boletos.ver'),
        ]);
    }

    /**
     * Muestra el boleto indicado.
     */
    public function show(Request $request, Boleto $boleto): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $boleto);

        $boleto->load(['pasajero', 'tarifa', 'asiento.vagon', 'reserva.viaje.ruta.paradas', 'validaciones.usuario']);

        if ($request->expectsJson()) {
            return response()->json($boleto);
        }

        return Inertia::render('boletos/Show', [
            'boleto' => $boleto,
            'puedeAnular' => $request->user()->can('anular', $boleto) && $boleto->puedeAnularse(),
        ]);
    }

    /**
     * Actualiza el boleto indicado.
     *
     * Los boletos se emiten mediante reservas y pagos; el único cambio manual permitido es anularlo.
     */
    public function update(Request $request, Boleto $boleto): JsonResponse|RedirectResponse
    {
        Gate::authorize('anular', $boleto);

        $request->validate([
            'estado_boleto' => ['required', Rule::in(['Anulado'])],
        ]);

        if (! $boleto->puedeAnularse()) {
            $mensaje = "No se puede anular un boleto en estado {$boleto->estado_boleto}";

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$mensaje}."]);

            return back();
        }

        $anterior = $boleto->estado_boleto;
        $boleto->anular();

        BitacoraAuditoria::registrar('Anular', $boleto, ['estado_boleto' => $anterior], ['estado_boleto' => 'Anulado']);

        if ($request->expectsJson()) {
            return response()->json($boleto);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El boleto {$boleto->codigo_boleto} fue anulado correctamente.",
        ]);

        return back();
    }
}
