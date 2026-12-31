<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RutaFerroviariaController extends Controller
{
    /**
     * Muestra un listado de las rutas ferroviarias.
     *
     * Quien no administra rutas solo ve las oficiales vigentes (activas).
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', RutaFerroviaria::class);

        $usuario = $request->user();
        $gestiona = $usuario->can('gestionar', RutaFerroviaria::class);

        $rutas = RutaFerroviaria::query()
            ->unless($gestiona, fn (Builder $query) => $query->activas())
            ->with('paradas')
            ->orderBy('nombre');

        if ($request->expectsJson()) {
            return response()->json($rutas->get());
        }

        return Inertia::render('rutas/Index', [
            'rutas' => $rutas->withCount('viajes')->get(),
            'estaciones' => $gestiona
                ? Estacion::activas()->orderBy('nombre')->get(['id_estacion', 'nombre'])
                : [],
            'permisos' => [
                'crear' => $usuario->can('create', RutaFerroviaria::class),
                'editar' => $usuario->tienePermiso('rutas.editar'),
                'eliminar' => $usuario->tienePermiso('rutas.eliminar'),
                'gestionarEstaciones' => $gestiona,
            ],
        ]);
    }

    /**
     * Muestra la ruta ferroviaria indicada junto con sus paradas y atractivos turísticos.
     */
    public function show(Request $request, RutaFerroviaria $ruta): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $ruta);

        $soloAutorizados = $request->user()->cannot('gestionar', AtractivoTuristico::class);

        $ruta->load([
            'paradas',
            'atractivos' => fn ($query) => $query->when($soloAutorizados, fn ($query) => $query->autorizados()),
        ]);

        if ($request->expectsJson()) {
            return response()->json($ruta);
        }

        return Inertia::render('rutas/Show', [
            'ruta' => $ruta->load([
                'viajes' => fn ($query) => $query->where('fecha_hora_salida', '>', now())->orderBy('fecha_hora_salida')->limit(10),
            ]),
        ]);
    }

    /**
     * Almacena una nueva ruta ferroviaria con sus paradas en orden.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', RutaFerroviaria::class);

        $data = $request->validate([
            'codigo_ruta' => ['required', 'string', 'max:20', 'unique:rutas_ferroviarias,codigo_ruta'],
            ...$this->rutaRules(),
        ], $this->mensajesDeParadas());

        $ruta = DB::transaction(function () use ($data): RutaFerroviaria {
            $ruta = RutaFerroviaria::create([
                ...Arr::except($data, 'paradas'),
                ...$this->extremos($data['paradas']),
            ]);

            $ruta->definirParadas($data['paradas']);

            return $ruta;
        });

        if ($request->expectsJson()) {
            return response()->json($ruta, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La ruta {$ruta->nombre} fue creada correctamente."]);

        return back();
    }

    /**
     * Actualiza la ruta ferroviaria indicada. Los cambios quedan publicados al instante.
     *
     * Una ruta con viajes activos no se puede desactivar.
     */
    public function update(Request $request, RutaFerroviaria $ruta): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $ruta);

        $data = $request->validate([
            'codigo_ruta' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('rutas_ferroviarias', 'codigo_ruta')->ignore($ruta->id_ruta, 'id_ruta')],
            ...collect($this->rutaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
        ], $this->mensajesDeParadas());

        $seDaDeBaja = ($data['estado_ruta'] ?? null) === 'Inactiva' && $ruta->estado_ruta !== 'Inactiva';

        if ($seDaDeBaja && $ruta->tieneViajesActivos()) {
            throw ValidationException::withMessages([
                'estado_ruta' => 'No se puede desactivar la ruta porque tiene viajes activos. Cancélalos o espera a que finalicen.',
            ]);
        }

        DB::transaction(function () use ($ruta, $data): void {
            $ruta->update(Arr::except($data, 'paradas'));

            if (isset($data['paradas'])) {
                $ruta->definirParadas($data['paradas']);
            }
        });

        if ($request->expectsJson()) {
            return response()->json($ruta->load('paradas'));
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
     * Obtiene los nombres de la primera y la última parada.
     *
     * @param  array<int, int|string>  $idsEstaciones
     * @return array{estacion_origen: string, estacion_destino: string}
     */
    protected function extremos(array $idsEstaciones): array
    {
        $ids = array_values($idsEstaciones);
        $nombres = Estacion::findMany($ids)->pluck('nombre', 'id_estacion');

        return [
            'estacion_origen' => $nombres[(int) $ids[0]],
            'estacion_destino' => $nombres[(int) $ids[count($ids) - 1]],
        ];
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
            'paradas' => ['required', 'array', 'min:2', 'max:30'],
            'paradas.*' => ['integer', 'distinct', Rule::exists('estaciones', 'id_estacion')->where('estado', 'Activa')],
            'distancia_km' => ['required', 'numeric', 'gt:0'],
            'estado_ruta' => ['sometimes', 'required', Rule::in(['Activa', 'Inactiva'])],
        ];
    }

    /**
     * Mensajes específicos para la lista ordenada de paradas.
     *
     * @return array<string, string>
     */
    protected function mensajesDeParadas(): array
    {
        return [
            'paradas.required' => 'Agrega al menos la estación de origen y la de destino.',
            'paradas.min' => 'La ruta necesita al menos una estación de origen y una de destino.',
            'paradas.*.distinct' => 'Una estación no puede repetirse en la misma ruta.',
            'paradas.*.exists' => 'La parada seleccionada no existe o está inactiva.',
        ];
    }
}
