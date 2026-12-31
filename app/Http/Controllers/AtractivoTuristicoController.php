<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AtractivoTuristicoController extends Controller
{
    /**
     * Muestra un listado de los atractivos turísticos.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', AtractivoTuristico::class);

        $usuario = $request->user();
        $gestiona = $usuario->can('create', AtractivoTuristico::class) || $usuario->tienePermiso('atractivos.editar');

        $atractivos = AtractivoTuristico::with('ruta')->orderBy('nombre_emprendimiento')->get();

        if ($request->expectsJson()) {
            return response()->json($atractivos);
        }

        if ($gestiona) {
            $atractivos->load('usuario:id_usuario,nombre,apellido');
        }

        return Inertia::render('atractivos/Index', [
            'atractivos' => $atractivos,
            'rutas' => RutaFerroviaria::orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'usuarios' => $gestiona
                ? Usuario::orderBy('apellido')->orderBy('nombre')->get(['id_usuario', 'nombre', 'apellido'])
                : [],
            'permisos' => [
                'crear' => $usuario->can('create', AtractivoTuristico::class),
                'editar' => $usuario->tienePermiso('atractivos.editar'),
                'eliminar' => $usuario->tienePermiso('atractivos.eliminar'),
                'acreditar' => $usuario->can('acreditar', AtractivoTuristico::class),
            ],
        ]);
    }

    /**
     * Muestra el atractivo turístico indicado.
     */
    public function show(Request $request, AtractivoTuristico $atractivo): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $atractivo);

        $atractivo->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($atractivo);
        }

        if ($request->user()->can('update', $atractivo)) {
            $atractivo->load('usuario:id_usuario,nombre,apellido');
        }

        return Inertia::render('atractivos/Show', [
            'atractivo' => $atractivo,
        ]);
    }

    /**
     * Almacena un nuevo atractivo turístico.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', AtractivoTuristico::class);

        $data = $request->validate($this->atractivoRules());

        if ($data['acreditado_oficial'] ?? false) {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        $atractivo = AtractivoTuristico::create($data)->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($atractivo, 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El atractivo {$atractivo->nombre_emprendimiento} fue registrado correctamente.",
        ]);

        return back();
    }

    /**
     * Actualiza el atractivo turístico indicado.
     *
     * Otorgar o revocar la acreditación oficial también requiere el permiso atractivos.acreditar.
     */
    public function update(Request $request, AtractivoTuristico $atractivo): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $atractivo);

        $data = $request->validate(
            collect($this->atractivoRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        );

        if (array_key_exists('acreditado_oficial', $data) && (bool) $data['acreditado_oficial'] !== $atractivo->acreditado_oficial) {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        $atractivo->update($data);

        if ($request->expectsJson()) {
            return response()->json($atractivo->load('ruta'));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El atractivo {$atractivo->nombre_emprendimiento} fue actualizado correctamente.",
        ]);

        return back();
    }

    /**
     * Elimina el atractivo turístico indicado.
     */
    public function destroy(Request $request, AtractivoTuristico $atractivo): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $atractivo);

        $atractivo->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Atractivo eliminado']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El atractivo fue eliminado correctamente.']);

        return to_route('atractivos.index');
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function atractivoRules(): array
    {
        return [
            'id_ruta' => ['required', 'integer', 'exists:rutas_ferroviarias,id_ruta'],
            'id_usuario' => ['nullable', 'integer', 'exists:usuarios,id_usuario'],
            'nombre_emprendimiento' => ['required', 'string', 'max:120'],
            'categoria' => ['required', 'string', 'max:50'],
            'descripcion' => ['required', 'string'],
            'acreditado_oficial' => ['sometimes', 'boolean'],
        ];
    }
}
