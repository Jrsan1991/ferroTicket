<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\IncidenciaOperativa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class IncidenciaOperativaController extends Controller
{
    /**
     * Muestra un listado de las incidencias operativas, de la más reciente a la más antigua.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', IncidenciaOperativa::class);

        return response()->json(
            IncidenciaOperativa::with(['viaje.ruta', 'usuario'])->latest('fecha_reporte')->get()
        );
    }

    /**
     * Muestra la incidencia operativa indicada.
     */
    public function show(IncidenciaOperativa $incidencia): JsonResponse
    {
        Gate::authorize('view', $incidencia);

        return response()->json($incidencia->load(['viaje.ruta', 'usuario']));
    }

    /**
     * Reporta una nueva incidencia operativa.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', IncidenciaOperativa::class);

        $data = $request->validate($this->incidenciaRules());

        $incidencia = IncidenciaOperativa::create([
            ...$data,
            'id_usuario' => $request->user()->id_usuario,
            'estado_incidencia' => 'Abierta',
            'fecha_reporte' => now(),
        ]);

        BitacoraAuditoria::registrar('Crear', $incidencia, valoresNuevos: $incidencia->toArray());

        return response()->json($incidencia->load('viaje.ruta'), 201);
    }

    /**
     * Actualiza la incidencia operativa indicada.
     *
     * Al resolver la incidencia se registra la fecha y hora de resolución; al reabrirla se limpia ese valor.
     */
    public function update(Request $request, IncidenciaOperativa $incidencia): JsonResponse
    {
        Gate::authorize('update', $incidencia);

        $data = $request->validate([
            ...collect($this->incidenciaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'estado_incidencia' => ['sometimes', 'required', Rule::in(['Abierta', 'En atencion', 'Resuelta'])],
        ]);

        if (isset($data['estado_incidencia']) && $data['estado_incidencia'] !== $incidencia->estado_incidencia) {
            $data['fecha_resolucion'] = $data['estado_incidencia'] === 'Resuelta' ? now() : null;
        }

        $anteriores = $incidencia->only(array_keys($data));
        $incidencia->update($data);

        BitacoraAuditoria::registrar('Actualizar', $incidencia, $anteriores, $incidencia->only(array_keys($data)));

        return response()->json($incidencia->load('viaje.ruta'));
    }

    /**
     * Elimina la incidencia operativa indicada.
     */
    public function destroy(IncidenciaOperativa $incidencia): JsonResponse
    {
        Gate::authorize('delete', $incidencia);

        BitacoraAuditoria::registrar('Eliminar', $incidencia, valoresAnteriores: $incidencia->toArray());

        $incidencia->delete();

        return response()->json(['mensaje' => 'Incidencia eliminada']);
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function incidenciaRules(): array
    {
        return [
            'id_viaje' => ['nullable', 'integer', 'exists:viajes,id_viaje'],
            'tipo_incidencia' => ['required', Rule::in(['Mecanica', 'Seguridad', 'Clima', 'Pasajero', 'Otra'])],
            'descripcion' => ['required', 'string'],
            'nivel_gravedad' => ['sometimes', 'required', Rule::in(['Baja', 'Media', 'Alta', 'Critica'])],
        ];
    }
}
