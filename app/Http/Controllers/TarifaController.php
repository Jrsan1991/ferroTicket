<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Tarifa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TarifaController extends Controller
{
    /**
     * Display a listing of the fares grouped by route.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Tarifa::class);

        return response()->json(
            Tarifa::with('ruta')->orderBy('id_ruta')->orderBy('tipo_pasajero')->get()
        );
    }

    /**
     * Display the given fare.
     */
    public function show(Tarifa $tarifa): JsonResponse
    {
        Gate::authorize('view', $tarifa);

        return response()->json($tarifa->load('ruta'));
    }

    /**
     * Store a newly created fare.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Tarifa::class);

        $data = $request->validate([
            ...$this->tarifaRules(),
            'fecha_fin_vigencia' => ['nullable', 'date', 'after_or_equal:fecha_inicio_vigencia'],
        ]);

        $tarifa = Tarifa::create($data);

        BitacoraAuditoria::registrar('Crear', $tarifa, valoresNuevos: $tarifa->toArray());

        return response()->json($tarifa->load('ruta'), 201);
    }

    /**
     * Update the given fare.
     */
    public function update(Request $request, Tarifa $tarifa): JsonResponse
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

        return response()->json($tarifa->load('ruta'));
    }

    /**
     * Remove the given fare.
     */
    public function destroy(Tarifa $tarifa): JsonResponse
    {
        Gate::authorize('delete', $tarifa);

        if ($tarifa->boletos()->exists()) {
            return response()->json(['mensaje' => 'La tarifa tiene boletos vendidos; desactívela en su lugar'], 409);
        }

        BitacoraAuditoria::registrar('Eliminar', $tarifa, valoresAnteriores: $tarifa->toArray());

        $tarifa->delete();

        return response()->json(['mensaje' => 'Tarifa eliminada']);
    }

    /**
     * Get the validation rules shared by store and update.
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
