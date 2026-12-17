<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Pasajero;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PasajeroController extends Controller
{
    /**
     * Display a listing of the passengers.
     *
     * Users without the reservas.ver permission only get the passengers of their own reservations.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Pasajero::class);

        $usuario = $request->user();

        return response()->json(
            Pasajero::with('reserva')
                ->unless($usuario->tienePermiso('reservas.ver'), fn ($query) => $query
                    ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
                ->orderBy('apellido')
                ->get()
        );
    }

    /**
     * Display the given passenger with their ticket.
     */
    public function show(Pasajero $pasajero): JsonResponse
    {
        Gate::authorize('view', $pasajero);

        return response()->json($pasajero->load(['reserva', 'boleto']));
    }

    /**
     * Correct the personal data of the given passenger.
     *
     * Passengers are created with their reservation, and their type cannot change
     * because it determined the fare already charged.
     */
    public function update(Request $request, Pasajero $pasajero): JsonResponse
    {
        Gate::authorize('update', $pasajero);

        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:60'],
            'apellido' => ['sometimes', 'required', 'string', 'max:60'],
            'identificacion' => [
                'sometimes', 'required', 'string', 'max:20',
                Rule::unique('pasajeros', 'identificacion')
                    ->where('id_reserva', $pasajero->id_reserva)
                    ->ignore($pasajero->id_pasajero, 'id_pasajero'),
            ],
            'fecha_nacimiento' => ['sometimes', 'nullable', 'date', 'before:today'],
        ]);

        if ($pasajero->reserva->estado_reserva === 'Cancelada') {
            return response()->json(['mensaje' => 'No se puede modificar un pasajero de una reserva cancelada'], 409);
        }

        $anteriores = $pasajero->only(array_keys($data));
        $pasajero->update($data);

        BitacoraAuditoria::registrar('Actualizar', $pasajero, $anteriores, $data);

        return response()->json($pasajero);
    }
}
