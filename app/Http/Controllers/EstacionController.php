<?php

namespace App\Http\Controllers;

use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class EstacionController extends Controller
{
    /**
     * Muestra el catálogo de estaciones con la cantidad de rutas que usa cada una.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Estacion::class);

        $estaciones = Estacion::withCount('rutas')->orderBy('nombre')->get();

        if ($request->expectsJson()) {
            return response()->json($estaciones);
        }

        $usuario = $request->user();

        return Inertia::render('estaciones/Index', [
            'estaciones' => $estaciones,
            'permisos' => [
                'crear' => $usuario->can('create', Estacion::class),
                'editar' => $usuario->tienePermiso('rutas.editar'),
                'eliminar' => $usuario->tienePermiso('rutas.eliminar'),
            ],
        ]);
    }

    /**
     * Registra una estación.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Estacion::class);

        $this->limpiarNombre($request);

        $estacion = Estacion::create($request->validate($this->estacionRules()));

        if ($request->expectsJson()) {
            return response()->json($estacion, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La estación {$estacion->nombre} fue creada correctamente."]);

        return back();
    }

    /**
     * Actualiza la estación y, si cambia de nombre, los extremos de las rutas que la usan.
     *
     * No se puede desactivar mientras forme parte de una ruta activa.
     */
    public function update(Request $request, Estacion $estacion): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $estacion);

        $this->limpiarNombre($request);

        $data = $request->validate(
            collect($this->estacionRules($estacion))->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        );

        if (($data['estado'] ?? null) === 'Inactiva' && $estacion->rutas()->activas()->exists()) {
            throw ValidationException::withMessages([
                'estado' => 'No se puede desactivar la estación porque forma parte de rutas activas.',
            ]);
        }

        DB::transaction(function () use ($estacion, $data): void {
            $estacion->update($data);

            if ($estacion->wasChanged('nombre')) {
                $estacion->rutas()->get()->each(fn (RutaFerroviaria $ruta) => $ruta->sincronizarExtremos());
            }
        });

        if ($request->expectsJson()) {
            return response()->json($estacion);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La estación {$estacion->nombre} fue actualizada correctamente."]);

        return back();
    }

    /**
     * Elimina una estación que no sea parada de ninguna ruta.
     */
    public function destroy(Request $request, Estacion $estacion): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $estacion);

        if ($estacion->rutas()->exists()) {
            $mensaje = 'La estación es parada de una o más rutas';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$mensaje}."]);

            return back();
        }

        $estacion->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Estación eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La estación fue eliminada correctamente.']);

        return back();
    }

    /**
     * Quita los espacios sobrantes del nombre antes de validarlo.
     */
    protected function limpiarNombre(Request $request): void
    {
        if (is_string($request->input('nombre'))) {
            $request->merge(['nombre' => Str::squish($request->input('nombre'))]);
        }
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function estacionRules(?Estacion $estacion = null): array
    {
        return [
            'nombre' => ['required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) use ($estacion): void {
                $existente = Estacion::buscarPorNombre((string) $value);

                if ($existente !== null && ! $existente->is($estacion)) {
                    $fail('Ya existe una estación con ese nombre.');
                }
            }],
            'referencia' => ['nullable', 'string', 'max:160'],
            'estado' => ['sometimes', 'required', Rule::in(Estacion::ESTADOS)],
        ];
    }
}
