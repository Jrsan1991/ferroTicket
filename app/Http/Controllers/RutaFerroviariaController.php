<?php

namespace App\Http\Controllers;

use App\Models\RutaFerroviaria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RutaFerroviariaController extends Controller
{
    /**
     * Muestra un listado de las rutas ferroviarias.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', RutaFerroviaria::class);

        if ($request->expectsJson()) {
            return response()->json(RutaFerroviaria::orderBy('nombre')->get());
        }

        $usuario = $request->user();

        return Inertia::render('rutas/Index', [
            'rutas' => RutaFerroviaria::withCount('viajes')->orderBy('nombre')->get(),
            'permisos' => [
                'crear' => $usuario->can('create', RutaFerroviaria::class),
                'editar' => $usuario->tienePermiso('rutas.editar'),
                'eliminar' => $usuario->tienePermiso('rutas.eliminar'),
            ],
        ]);
    }

    /**
     * Muestra la ruta ferroviaria indicada junto con sus atractivos turísticos.
     */
    public function show(Request $request, RutaFerroviaria $ruta): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $ruta);

        if ($request->expectsJson()) {
            return response()->json($ruta->load('atractivos'));
        }

        return Inertia::render('rutas/Show', [
            'ruta' => $ruta->load([
                'atractivos',
                'viajes' => fn ($query) => $query->where('fecha_hora_salida', '>', now())->orderBy('fecha_hora_salida')->limit(10),
            ]),
        ]);
    }

    /**
     * Almacena una nueva ruta ferroviaria.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', RutaFerroviaria::class);

        $data = $request->validate([
            'codigo_ruta' => ['required', 'string', 'max:20', 'unique:rutas_ferroviarias,codigo_ruta'],
            ...$this->rutaRules(),
        ]);

        $ruta = RutaFerroviaria::create($data);

        if ($request->expectsJson()) {
            return response()->json($ruta, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La ruta {$ruta->nombre} fue creada correctamente."]);

        return back();
    }

    /**
     * Actualiza la ruta ferroviaria indicada.
     */
    public function update(Request $request, RutaFerroviaria $ruta): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $ruta);

        $data = $request->validate([
            'codigo_ruta' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('rutas_ferroviarias', 'codigo_ruta')->ignore($ruta->id_ruta, 'id_ruta')],
            ...collect($this->rutaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        ]);

        $ruta->update($data);

        if ($request->expectsJson()) {
            return response()->json($ruta);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La ruta {$ruta->nombre} fue actualizada correctamente."]);

        return back();
    }

    /**
     * Elimina la ruta ferroviaria indicada.
     */
    public function destroy(Request $request, RutaFerroviaria $ruta): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $ruta);

        $conflicto = match (true) {
            $ruta->viajes()->exists() => 'La ruta tiene viajes asignados',
            $ruta->atractivos()->exists() => 'La ruta tiene atractivos turísticos asociados',
            $ruta->tarifas()->exists() => 'La ruta tiene tarifas asociadas',
            default => null,
        };

        if ($conflicto !== null) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $conflicto], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$conflicto}."]);

            return back();
        }

        $ruta->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Ruta eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La ruta fue eliminada correctamente.']);

        return to_route('rutas.index');
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function rutaRules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:120'],
            'estacion_origen' => ['required', 'string', 'max:80'],
            'estacion_destino' => ['required', 'string', 'max:80', 'different:estacion_origen'],
            'paradas_intermedias' => ['nullable', 'string'],
            'distancia_km' => ['required', 'numeric', 'gt:0'],
            'estado_ruta' => ['sometimes', 'required', Rule::in(['Activa', 'Inactiva'])],
        ];
    }
}
