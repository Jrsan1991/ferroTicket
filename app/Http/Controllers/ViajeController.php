<?php

namespace App\Http\Controllers;

use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ViajeController extends Controller
{
    /**
     * Display a listing of the trips, soonest first.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Viaje::class);

        return response()->json(Viaje::with('ruta')->orderBy('fecha_hora_salida')->get());
    }

    /**
     * Display the given trip.
     */
    public function show(Viaje $viaje): JsonResponse
    {
        Gate::authorize('view', $viaje);

        return response()->json($viaje->load('ruta'));
    }

    /**
     * Store a newly created trip.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Viaje::class);

        $data = $request->validate([
            'id_ruta' => ['required', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')->where('estado_ruta', 'Activa')],
            'fecha_hora_salida' => ['required', 'date', 'after:now'],
            'fecha_hora_llegada' => ['nullable', 'date', 'after:fecha_hora_salida'],
            'capacidad_total' => ['required', 'integer', 'min:1'],
            'asientos_disponibles' => ['nullable', 'integer', 'min:0', 'lte:capacidad_total'],
            'precio_base' => ['required', 'numeric', 'min:0'],
            'estado_viaje' => ['sometimes', 'required', Rule::in($this->estados())],
        ]);

        $data['asientos_disponibles'] ??= $data['capacidad_total'];

        return response()->json(Viaje::create($data)->load('ruta'), 201);
    }

    /**
     * Update the given trip.
     */
    public function update(Request $request, Viaje $viaje): JsonResponse
    {
        Gate::authorize('update', $viaje);

        $data = $request->validate([
            'id_ruta' => ['sometimes', 'required', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')->where('estado_ruta', 'Activa')],
            'fecha_hora_salida' => ['sometimes', 'required', 'date'],
            'fecha_hora_llegada' => ['sometimes', 'nullable', 'date'],
            'capacidad_total' => ['sometimes', 'required', 'integer', 'min:1'],
            'asientos_disponibles' => ['sometimes', 'required', 'integer', 'min:0'],
            'precio_base' => ['sometimes', 'required', 'numeric', 'min:0'],
            'estado_viaje' => ['sometimes', 'required', Rule::in($this->estados())],
        ]);

        $viaje->fill($data);
        $this->validarConsistencia($viaje);
        $viaje->save();

        return response()->json($viaje->load('ruta'));
    }

    /**
     * Remove the given trip.
     */
    public function destroy(Viaje $viaje): JsonResponse
    {
        Gate::authorize('delete', $viaje);

        if ($viaje->reservas()->exists()) {
            return response()->json(['mensaje' => 'El viaje tiene reservas asociadas'], 409);
        }

        $viaje->delete();

        return response()->json(['mensaje' => 'Viaje eliminado']);
    }

    /**
     * Ensure the partially updated trip still has coherent times and seats.
     *
     * @throws ValidationException
     */
    protected function validarConsistencia(Viaje $viaje): void
    {
        $errores = [];

        if ($viaje->fecha_hora_llegada && $viaje->fecha_hora_llegada->lte($viaje->fecha_hora_salida)) {
            $errores['fecha_hora_llegada'] = 'La fecha de llegada debe ser posterior a la de salida.';
        }

        if ($viaje->asientos_disponibles > $viaje->capacidad_total) {
            $errores['asientos_disponibles'] = 'Los asientos disponibles no pueden superar la capacidad total.';
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * The allowed trip states.
     *
     * @return array<int, string>
     */
    protected function estados(): array
    {
        return ['Programado', 'En curso', 'Finalizado', 'Cancelado'];
    }
}
