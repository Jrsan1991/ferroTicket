<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TarifaController extends Controller
{
    /**
     * Muestra un listado de las tarifas agrupadas por ruta.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Tarifa::class);

        $tarifas = Tarifa::with('ruta')->orderBy('id_ruta')->orderBy('tipo_pasajero')->get();

        if ($request->expectsJson()) {
            return response()->json($tarifas);
        }

        $usuario = $request->user();

        return Inertia::render('tarifas/Index', [
            'tarifas' => $tarifas,
            'rutas' => RutaFerroviaria::orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'tiposPasajero' => Tarifa::TIPOS_PASAJERO,
            'permisos' => [
                'crear' => $usuario->can('create', Tarifa::class),
                'editar' => $usuario->tienePermiso('tarifas.editar'),
                'eliminar' => $usuario->tienePermiso('tarifas.eliminar'),
            ],
        ]);
    }

    /**
     * Muestra la tarifa indicada.
     */
    public function show(Tarifa $tarifa): JsonResponse
    {
        Gate::authorize('view', $tarifa);

        return response()->json($tarifa->load('ruta'));
    }

    /**
     * Almacena una nueva tarifa.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Tarifa::class);

        $data = $request->validate([
            ...$this->tarifaRules(),
            'fecha_fin_vigencia' => ['nullable', 'date', 'after_or_equal:fecha_inicio_vigencia'],
        ]);

        $tarifa = Tarifa::create($data);

        BitacoraAuditoria::registrar('Crear', $tarifa, valoresNuevos: $tarifa->toArray());

        if ($request->expectsJson()) {
            return response()->json($tarifa->load('ruta'), 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue creada correctamente.']);

        return back();
    }

    /**
     * Actualiza la tarifa indicada.
     */
    public function update(Request $request, Tarifa $tarifa): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $tarifa);

        $data = $request->validate([
            ...collect($this->tarifaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'fecha_fin_vigencia' => ['sometimes', 'nullable', 'date'],
        ]);

        $anteriores = $tarifa->only(array_keys($data));
        $tarifa->fill($data);

        if ($tarifa->fecha_fin_vigencia && $tarifa->fecha_fin_vigencia->lt($tarifa->fecha_inicio_vigencia)) {
            throw ValidationException::withMessages([
                'fecha_fin_vigencia' => 'La fecha de fin de vigencia debe ser igual o posterior a la de inicio.',
            ]);
        }

        $tarifa->save();

        BitacoraAuditoria::registrar('Actualizar', $tarifa, $anteriores, $tarifa->only(array_keys($data)));

        if ($request->expectsJson()) {
            return response()->json($tarifa->load('ruta'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue actualizada correctamente.']);

        return back();
    }

    /**
     * Elimina la tarifa indicada.
     */
    public function destroy(Request $request, Tarifa $tarifa): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $tarifa);

        if ($tarifa->boletos()->exists()) {
            $mensaje = 'La tarifa tiene boletos vendidos; desactívela en su lugar';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$mensaje}."]);

            return back();
        }

        BitacoraAuditoria::registrar('Eliminar', $tarifa, valoresAnteriores: $tarifa->toArray());

        $tarifa->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Tarifa eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue eliminada correctamente.']);

        return back();
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function tarifaRules(): array
    {
        return [
            'id_ruta' => ['required', 'integer', 'exists:rutas_ferroviarias,id_ruta'],
            'tipo_pasajero' => ['required', Rule::in(Tarifa::TIPOS_PASAJERO)],
            'precio' => ['required', 'numeric', 'min:0'],
            'fecha_inicio_vigencia' => ['required', 'date'],
            'activa' => ['sometimes', 'boolean'],
        ];
    }
}
