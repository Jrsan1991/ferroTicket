<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AtractivoTuristicoController extends Controller
{
    /**
     * Muestra un listado de los atractivos turísticos.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', AtractivoTuristico::class);

        return response()->json(AtractivoTuristico::with('ruta')->orderBy('nombre_emprendimiento')->get());
    }

    /**
     * Muestra el atractivo turístico indicado.
     */
    public function show(AtractivoTuristico $atractivo): JsonResponse
    {
        Gate::authorize('view', $atractivo);

        return response()->json($atractivo->load('ruta'));
    }

    /**
     * Almacena un nuevo atractivo turístico.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', AtractivoTuristico::class);

        $data = $request->validate($this->atractivoRules());

        if ($data['acreditado_oficial'] ?? false) {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        return response()->json(AtractivoTuristico::create($data)->load('ruta'), 201);
    }

    /**
     * Actualiza el atractivo turístico indicado.
     *
     * Otorgar o revocar la acreditación oficial también requiere el permiso atractivos.acreditar.
     */
    public function update(Request $request, AtractivoTuristico $atractivo): JsonResponse
    {
        Gate::authorize('update', $atractivo);

        $data = $request->validate(
            collect($this->atractivoRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        );

        if (array_key_exists('acreditado_oficial', $data) && (bool) $data['acreditado_oficial'] !== $atractivo->acreditado_oficial) {
            Gate::authorize('acreditar', AtractivoTuristico::class);
        }

        $atractivo->update($data);

        return response()->json($atractivo->load('ruta'));
    }

    /**
     * Elimina el atractivo turístico indicado.
     */
    public function destroy(AtractivoTuristico $atractivo): JsonResponse
    {
        Gate::authorize('delete', $atractivo);

        $atractivo->delete();

        return response()->json(['mensaje' => 'Atractivo eliminado']);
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
