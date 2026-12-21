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
     * Muestra un listado de los pasajeros.
     *
     * Los usuarios sin el permiso reservas.ver solo obtienen los pasajeros de sus propias reservas.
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
     * Muestra el pasajero indicado junto con su boleto.
     */
    public function show(Pasajero $pasajero): JsonResponse
    {
        Gate::authorize('view', $pasajero);

        return response()->json($pasajero->load(['reserva', 'boleto']));
    }

    /**
     * Corrige los datos personales del pasajero indicado.
     *
     * Los pasajeros se crean junto con su reserva y su tipo no puede cambiarse
     * porque determinó la tarifa ya cobrada.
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
