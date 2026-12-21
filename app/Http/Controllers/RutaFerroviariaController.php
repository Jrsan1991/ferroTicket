<?php

namespace App\Http\Controllers;

use App\Models\RutaFerroviaria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RutaFerroviariaController extends Controller
{
    /**
     * Muestra un listado de las rutas ferroviarias.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', RutaFerroviaria::class);

        return response()->json(RutaFerroviaria::orderBy('nombre')->get());
    }

    /**
     * Muestra la ruta ferroviaria indicada junto con sus atractivos turísticos.
     */
    public function show(RutaFerroviaria $ruta): JsonResponse
    {
        Gate::authorize('view', $ruta);

        return response()->json($ruta->load('atractivos'));
    }

    /**
     * Almacena una nueva ruta ferroviaria.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', RutaFerroviaria::class);

        $data = $request->validate([
            'codigo_ruta' => ['required', 'string', 'max:20', 'unique:rutas_ferroviarias,codigo_ruta'],
            ...$this->rutaRules(),
        ]);

        return response()->json(RutaFerroviaria::create($data), 201);
    }

    /**
     * Actualiza la ruta ferroviaria indicada.
     */
    public function update(Request $request, RutaFerroviaria $ruta): JsonResponse
    {
        Gate::authorize('update', $ruta);

        $data = $request->validate([
            'codigo_ruta' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('rutas_ferroviarias', 'codigo_ruta')->ignore($ruta->id_ruta, 'id_ruta')],
            ...collect($this->rutaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        ]);

        $ruta->update($data);

        return response()->json($ruta);
    }

    /**
     * Elimina la ruta ferroviaria indicada.
     */
    public function destroy(RutaFerroviaria $ruta): JsonResponse
    {
        Gate::authorize('delete', $ruta);

        if ($ruta->viajes()->exists()) {
            return response()->json(['mensaje' => 'La ruta tiene viajes asignados'], 409);
        }

        if ($ruta->atractivos()->exists()) {
            return response()->json(['mensaje' => 'La ruta tiene atractivos turísticos asociados'], 409);
        }

        if ($ruta->tarifas()->exists()) {
            return response()->json(['mensaje' => 'La ruta tiene tarifas asociadas'], 409);
        }

        $ruta->delete();

        return response()->json(['mensaje' => 'Ruta eliminada']);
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
