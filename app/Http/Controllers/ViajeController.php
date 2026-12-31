<?php

namespace App\Http\Controllers;

use App\Models\RutaFerroviaria;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ViajeController extends Controller
{
    /**
     * Muestra un listado de los viajes, del más próximo al más lejano.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Viaje::class);

        $viajes = Viaje::with('ruta')->orderBy('fecha_hora_salida')->get();

        if ($request->expectsJson()) {
            return response()->json($viajes);
        }

        $usuario = $request->user();

        return Inertia::render('viajes/Index', [
            'viajes' => $viajes,
            'rutas' => RutaFerroviaria::activas()->orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'estados' => $this->estados(),
            'permisos' => [
                'crear' => $usuario->can('create', Viaje::class),
                'editar' => $usuario->tienePermiso('viajes.editar'),
                'eliminar' => $usuario->tienePermiso('viajes.eliminar'),
            ],
        ]);
    }

    /**
     * Muestra el viaje indicado.
     */
    public function show(Request $request, Viaje $viaje): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $viaje);

        $viaje->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($viaje);
        }

        return Inertia::render('viajes/Show', [
            'viaje' => $viaje->loadCount('reservas'),
            'puedeReservar' => $viaje->aceptaReservas() && $viaje->asientos_disponibles > 0,
        ]);
    }

    /**
     * Almacena un nuevo viaje.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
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

        $viaje = Viaje::create($data)->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($viaje, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El viaje fue programado correctamente.']);

        return back();
    }

    /**
     * Actualiza el viaje indicado.
     */
    public function update(Request $request, Viaje $viaje): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json($viaje->load('ruta'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El viaje fue actualizado correctamente.']);

        return back();
    }

    /**
     * Elimina el viaje indicado.
     */
    public function destroy(Request $request, Viaje $viaje): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $viaje);

        if ($viaje->reservas()->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'El viaje tiene reservas asociadas'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se puede eliminar el viaje porque tiene reservas asociadas.']);

            return back();
        }

        $viaje->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Viaje eliminado']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El viaje fue eliminado correctamente.']);

        return to_route('viajes.index');
    }

    /**
     * Verifica que el viaje actualizado parcialmente siga teniendo horarios y asientos coherentes.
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
     * Estados permitidos para un viaje.
     *
     * @return array<int, string>
     */
    protected function estados(): array
    {
        return ['Programado', 'En curso', 'Finalizado', 'Cancelado'];
    }
}
