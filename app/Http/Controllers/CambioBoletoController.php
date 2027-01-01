<?php

namespace App\Http\Controllers;

use App\Actions\Boletos\ReprogramarBoleto;
use App\Models\Boleto;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CambioBoletoController extends Controller
{
    /**
     * Cambia la fecha de un boleto. Exige el mismo permiso que anularlo, porque lo invalida.
     */
    public function store(Request $request, Boleto $boleto, ReprogramarBoleto $reprogramar): JsonResponse|RedirectResponse
    {
        Gate::authorize('anular', $boleto);

        $datos = $request->validate([
            'id_viaje' => ['required', 'integer', 'exists:viajes,id_viaje'],
            'id_asiento' => ['nullable', 'integer'],
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $nuevo = $reprogramar(
            $boleto,
            Viaje::findOrFail($request->integer('id_viaje')),
            $datos['motivo'],
            $request->user(),
            isset($datos['id_asiento']) ? (int) $datos['id_asiento'] : null,
        );

        if ($request->expectsJson()) {
            return response()->json($nuevo->load(['pasajero', 'asiento.vagon', 'viaje.ruta']), 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Fecha cambiada. El boleto anterior quedó sin validez y se emitió {$nuevo->codigo_boleto}.",
        ]);

        return to_route('boletos.show', $nuevo);
    }
}
