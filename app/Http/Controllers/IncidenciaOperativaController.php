<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\IncidenciaOperativa;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class IncidenciaOperativaController extends Controller
{
    /**
     * Tipos de incidencia permitidos.
     *
     * @var array<int, string>
     */
    public const TIPOS = ['Mecanica', 'Seguridad', 'Clima', 'Pasajero', 'Otra'];

    /**
     * Niveles de gravedad permitidos.
     *
     * @var array<int, string>
     */
    public const GRAVEDADES = ['Baja', 'Media', 'Alta', 'Critica'];

    /**
     * Estados permitidos para una incidencia.
     *
     * @var array<int, string>
     */
    public const ESTADOS = ['Abierta', 'En atencion', 'Resuelta'];

    /**
     * Muestra un listado de las incidencias operativas, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', IncidenciaOperativa::class);

        $incidencias = IncidenciaOperativa::with(['viaje.ruta', 'usuario'])->latest('fecha_reporte')->get();

        if ($request->expectsJson()) {
            return response()->json($incidencias);
        }

        $usuario = $request->user();

        return Inertia::render('incidencias/Index', [
            'incidencias' => $incidencias,
            'viajes' => Viaje::with('ruta')->latest('fecha_hora_salida')->limit(100)->get(),
            'tipos' => self::TIPOS,
            'gravedades' => self::GRAVEDADES,
            'estados' => self::ESTADOS,
            'permisos' => [
                'crear' => $usuario->can('create', IncidenciaOperativa::class),
                'editar' => $usuario->tienePermiso('incidencias.editar'),
                'eliminar' => $usuario->tienePermiso('incidencias.eliminar'),
            ],
        ]);
    }

    /**
     * Muestra la incidencia operativa indicada.
     */
    public function show(Request $request, IncidenciaOperativa $incidencia): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $incidencia);

        $incidencia->load(['viaje.ruta', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($incidencia);
        }

        return Inertia::render('incidencias/Show', [
            'incidencia' => $incidencia,
        ]);
    }

    /**
     * Reporta una nueva incidencia operativa.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json($incidencia->load('viaje.ruta'), 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La incidencia fue reportada correctamente.']);

        return back();
    }

    /**
     * Actualiza la incidencia operativa indicada.
     *
     * Al resolver la incidencia se registra la fecha y hora de resolución; al reabrirla se limpia ese valor.
     */
    public function update(Request $request, IncidenciaOperativa $incidencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $incidencia);

        $data = $request->validate([
            ...collect($this->incidenciaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'estado_incidencia' => ['sometimes', 'required', Rule::in(self::ESTADOS)],
        ]);

        if (isset($data['estado_incidencia']) && $data['estado_incidencia'] !== $incidencia->estado_incidencia) {
            $data['fecha_resolucion'] = $data['estado_incidencia'] === 'Resuelta' ? now() : null;
        }

        $anteriores = $incidencia->only(array_keys($data));
        $incidencia->update($data);

        BitacoraAuditoria::registrar('Actualizar', $incidencia, $anteriores, $incidencia->only(array_keys($data)));

        if ($request->expectsJson()) {
            return response()->json($incidencia->load('viaje.ruta'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La incidencia fue actualizada correctamente.']);

        return back();
    }

    /**
     * Elimina la incidencia operativa indicada.
     */
    public function destroy(Request $request, IncidenciaOperativa $incidencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $incidencia);

        BitacoraAuditoria::registrar('Eliminar', $incidencia, valoresAnteriores: $incidencia->toArray());

        $incidencia->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Incidencia eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La incidencia fue eliminada correctamente.']);

        return to_route('incidencias.index');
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
            'tipo_incidencia' => ['required', Rule::in(self::TIPOS)],
            'descripcion' => ['required', 'string'],
            'nivel_gravedad' => ['sometimes', 'required', Rule::in(self::GRAVEDADES)],
        ];
    }
}
