<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\ReglaDescuento;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Descuentos de ley por categoría. No se eliminan: se desactivan, para conservar el historial.
 */
class ReglaDescuentoController extends Controller
{
    /**
     * Lista las reglas de descuento, la más reciente primero en cada categoría.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', ReglaDescuento::class);

        return response()->json(
            ReglaDescuento::orderBy('tipo_pasajero')
                ->orderByDesc('fecha_inicio_vigencia')
                ->orderByDesc('id_regla')
                ->get(),
        );
    }

    /**
     * Registra el descuento de una categoría.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', ReglaDescuento::class);

        $data = $request->validate([
            ...$this->reglaRules(),
            'fecha_fin_vigencia' => ['nullable', 'date', 'after_or_equal:fecha_inicio_vigencia'],
        ]);

        $regla = ReglaDescuento::create($data);

        BitacoraAuditoria::registrar('Crear', $regla, valoresNuevos: $regla->toArray());

        if ($request->expectsJson()) {
            return response()->json($regla, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El descuento fue registrado correctamente.']);

        return back();
    }

    /**
     * Actualiza una regla de descuento.
     *
     * Si ya rigió y cambia el porcentaje, se conserva tal cual y el cambio queda
     * como una versión nueva.
     */
    public function update(Request $request, ReglaDescuento $regla): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $regla);

        $data = $request->validate([
            ...collect($this->reglaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'fecha_fin_vigencia' => ['sometimes', 'nullable', 'date'],
        ]);

        $anteriores = $regla->only(array_keys($data));
        $regla->fill($data);

        if ($regla->fecha_fin_vigencia && $regla->fecha_fin_vigencia->lt($regla->fecha_inicio_vigencia)) {
            throw ValidationException::withMessages([
                'fecha_fin_vigencia' => 'La fecha de fin de vigencia debe ser igual o posterior a la de inicio.',
            ]);
        }

        $original = $regla->fresh();

        if ($original !== null && $regla->isDirty(['porcentaje', 'tipo_pasajero']) && $original->tieneHistorial()) {
            $anteriores = ['id_regla' => $original->id_regla, ...$original->only(array_keys($data))];
            $regla = DB::transaction(fn (): ReglaDescuento => $original->nuevaVersion($data, 'porcentaje'));
        } else {
            $regla->save();
        }

        BitacoraAuditoria::registrar('Actualizar', $regla, $anteriores, $regla->only(array_keys($data)));

        if ($request->expectsJson()) {
            return response()->json($regla);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El descuento fue actualizado correctamente.']);

        return back();
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function reglaRules(): array
    {
        return [
            'tipo_pasajero' => ['required', Rule::in(ReglaDescuento::categorias())],
            'porcentaje' => ['required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'requisito' => ['nullable', 'string', 'max:255'],
            'fecha_inicio_vigencia' => ['required', 'date'],
            'activa' => ['sometimes', 'boolean'],
        ];
    }
}
