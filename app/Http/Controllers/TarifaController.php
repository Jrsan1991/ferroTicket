<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\ReglaDescuento;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class TarifaController extends Controller
{
    /**
     * Muestra un listado de las tarifas agrupadas por ruta.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Tarifa::class);

        $tarifas = Tarifa::with('ruta')
            ->orderBy('id_ruta')
            ->orderBy('tipo_pasajero')
            ->orderByDesc('fecha_inicio_vigencia')
            ->orderByDesc('id_tarifa')
            ->get();

        if ($request->expectsJson()) {
            return response()->json($tarifas);
        }

        $usuario = $request->user();

        return Inertia::render('tarifas/Index', [
            'tarifas' => $tarifas,
            'rutas' => RutaFerroviaria::orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'tiposPasajero' => Tarifa::TIPOS_PASAJERO,
            'reglas' => ReglaDescuento::orderBy('tipo_pasajero')->orderByDesc('fecha_inicio_vigencia')->orderByDesc('id_regla')->get(),
            'categoriasConDescuento' => ReglaDescuento::categorias(),
            'hoy' => Tarifa::hoy(),
            'permisos' => [
                'crear' => $usuario->can('create', Tarifa::class),
                'editar' => $usuario->tienePermiso('tarifas.editar'),
                'eliminar' => $usuario->tienePermiso('tarifas.eliminar'),
            ],
        ]);
    }

    /**
     * Calcula lo que paga cada categoría en una ruta y una fecha de viaje.
     */
    public function cotizar(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Tarifa::class);

        $data = $request->validate([
            'id_ruta' => ['required', 'integer', 'exists:rutas_ferroviarias,id_ruta'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'cantidades' => ['sometimes', 'array:'.implode(',', Tarifa::TIPOS_PASAJERO)],
            'cantidades.*' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        $fecha = CarbonImmutable::parse($data['fecha'], config('ferrocarril.zona_horaria'));
        $total = 0;
        $incompleta = false;
        $categorias = [];

        foreach (Tarifa::TIPOS_PASAJERO as $tipo) {
            $cotizacion = Tarifa::cotizar((int) $data['id_ruta'], $tipo, $fecha);
            $cantidad = (int) ($data['cantidades'][$tipo] ?? 0);
            $subtotal = $cotizacion === null ? null : $cotizacion['centavos'] * $cantidad;

            $total += $subtotal ?? 0;
            $incompleta = $incompleta || ($cotizacion === null && $cantidad > 0);

            $categorias[] = [
                'tipo_pasajero' => $tipo,
                'precio_base' => $cotizacion['precio_base'] ?? null,
                'porcentaje' => $cotizacion['porcentaje'] ?? null,
                'precio' => $cotizacion['precio'] ?? null,
                'requisito' => $tipo === Tarifa::TIPO_BASE ? null : ReglaDescuento::vigentePara($tipo, $fecha)?->requisito,
                'cantidad' => $cantidad,
                'subtotal' => $subtotal === null ? null : Tarifa::desdeCentesimas($subtotal),
            ];
        }

        return response()->json([
            'fecha' => $data['fecha'],
            'categorias' => $categorias,
            'total' => $incompleta ? null : Tarifa::desdeCentesimas($total),
        ]);
    }

    /**
     * Muestra la tarifa indicada.
     */
    public function show(Tarifa $tarifa): JsonResponse
    {
        Gate::authorize('view', $tarifa);

        return response()->json($tarifa->load('ruta'));
    }

    /**
     * Almacena una nueva tarifa.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Tarifa::class);

        $data = $request->validate([
            ...$this->tarifaRules(),
            'fecha_fin_vigencia' => ['nullable', 'date', 'after_or_equal:fecha_inicio_vigencia'],
        ]);

        $tarifa = Tarifa::create($data);

        BitacoraAuditoria::registrar('Crear', $tarifa, valoresNuevos: $tarifa->toArray());

        if ($request->expectsJson()) {
            return response()->json($tarifa->load('ruta'), 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue creada correctamente.']);

        return back();
    }

    /**
     * Actualiza la tarifa indicada.
     *
     * Si la tarifa ya rigió y cambia su precio, se conserva tal cual y el cambio
     * queda como una versión nueva. Las ventas pasadas guardan su propio precio.
     */
    public function update(Request $request, Tarifa $tarifa): JsonResponse|RedirectResponse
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

        $original = $tarifa->fresh();

        if ($original !== null && $tarifa->isDirty(['precio', 'id_ruta', 'tipo_pasajero']) && $original->tieneHistorial()) {
            $anteriores = ['id_tarifa' => $original->id_tarifa, ...$original->only(array_keys($data))];
            $tarifa = DB::transaction(fn (): Tarifa => $original->nuevaVersion($data, 'precio'));
        } else {
            $tarifa->save();
        }

        BitacoraAuditoria::registrar('Actualizar', $tarifa, $anteriores, $tarifa->only(array_keys($data)));

        if ($request->expectsJson()) {
            return response()->json($tarifa->load('ruta'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue actualizada correctamente.']);

        return back();
    }

    /**
     * Elimina la tarifa indicada.
     */
    public function destroy(Request $request, Tarifa $tarifa): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $tarifa);

        if ($tarifa->boletos()->exists()) {
            $mensaje = 'La tarifa tiene boletos vendidos; desactívela en su lugar';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$mensaje}."]);

            return back();
        }

        BitacoraAuditoria::registrar('Eliminar', $tarifa, valoresAnteriores: $tarifa->toArray());

        $tarifa->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Tarifa eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La tarifa fue eliminada correctamente.']);

        return back();
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function tarifaRules(): array
    {
        return [
            'id_ruta' => ['required', 'integer', 'exists:rutas_ferroviarias,id_ruta'],
            'tipo_pasajero' => ['required', Rule::in(Tarifa::TIPOS_PASAJERO)],
            'precio' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'fecha_inicio_vigencia' => ['required', 'date'],
            'activa' => ['sometimes', 'boolean'],
        ];
    }
}
