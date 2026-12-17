<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class BoletoController extends Controller
{
    /**
     * Display a listing of the tickets, newest first.
     *
     * Users without the boletos.ver permission only get the tickets of their own reservations.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Boleto::class);

        $usuario = $request->user();

        return response()->json(
            Boleto::with(['pasajero', 'reserva.viaje.ruta'])
                ->unless($usuario->tienePermiso('boletos.ver'), fn ($query) => $query
                    ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
                ->latest()
                ->get()
        );
    }

    /**
     * Display the given ticket.
     */
    public function show(Boleto $boleto): JsonResponse
    {
        Gate::authorize('view', $boleto);

        return response()->json($boleto->load(['pasajero', 'tarifa', 'reserva.viaje.ruta', 'validaciones']));
    }

    /**
     * Update the given ticket.
     *
     * Tickets are issued through reservations and payments; the only manual change is voiding one.
     */
    public function update(Request $request, Boleto $boleto): JsonResponse
    {
        Gate::authorize('anular', $boleto);

        $request->validate([
            'estado_boleto' => ['required', Rule::in(['Anulado'])],
        ]);

        if (! $boleto->puedeAnularse()) {
            return response()->json(['mensaje' => "No se puede anular un boleto en estado {$boleto->estado_boleto}"], 409);
        }

        $anterior = $boleto->estado_boleto;
        $boleto->anular();

        BitacoraAuditoria::registrar('Anular', $boleto, ['estado_boleto' => $anterior], ['estado_boleto' => 'Anulado']);

        return response()->json($boleto);
    }
}
