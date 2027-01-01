<?php

namespace App\Http\Controllers;

use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\ReglaAlerta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Panel de alertas de seguridad (RF-09.3): severidad, flujo de atención con su bitácora de
 * respuesta y los umbrales de detección.
 */
class AlertaSeguridadController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', AlertaSeguridad::class);

        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(AlertaSeguridad::ESTADOS)],
            'severidad' => ['nullable', Rule::in(AlertaSeguridad::SEVERIDADES)],
        ]);

        $alertas = AlertaSeguridad::query()
            ->when($filtros['estado'] ?? null, fn ($query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['severidad'] ?? null, fn ($query, string $severidad) => $query->where('severidad', $severidad))
            // Las abiertas primero, de la más grave a la menos, y dentro de eso la más reciente.
            ->orderByRaw('CASE WHEN estado = ? THEN 1 ELSE 0 END', [AlertaSeguridad::RESUELTA])
            ->orderByRaw('CASE severidad WHEN ? THEN 0 WHEN ? THEN 1 WHEN ? THEN 2 ELSE 3 END', ['Crítica', 'Alta', 'Media'])
            ->latest('ultima_deteccion_en')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json($alertas);
        }

        return Inertia::render('seguridad/Alertas', [
            'alertas' => $alertas,
            'filtros' => [
                'estado' => $filtros['estado'] ?? null,
                'severidad' => $filtros['severidad'] ?? null,
            ],
            'estados' => AlertaSeguridad::ESTADOS,
            'severidades' => AlertaSeguridad::SEVERIDADES,
            'resumen' => AlertaSeguridad::query()
                ->toBase()
                ->selectRaw('estado, COUNT(*) AS total')
                ->groupBy('estado')
                ->pluck('total', 'estado'),
            'reglas' => ReglaAlerta::orderBy('id_regla')->get(),
            'puedeConfigurar' => $request->user()->can('configurar', AlertaSeguridad::class),
        ]);
    }

    public function show(Request $request, AlertaSeguridad $alerta): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $alerta);

        $alerta->load(['usuario', 'resolutor', 'seguimientos.usuario']);

        if ($request->expectsJson()) {
            return response()->json($alerta);
        }

        $ventana = ReglaAlerta::where('clave', $alerta->regla)->value('ventana_minutos') ?? 60;

        return Inertia::render('seguridad/Alerta', [
            'alerta' => $alerta,
            'siguientes' => AlertaSeguridad::TRANSICIONES[$alerta->estado],
            'puedeAtender' => $request->user()->can('update', $alerta),
            // Lo que la bitácora anotó alrededor de la detección, del mismo origen.
            'evidencias' => $request->user()->can('viewAny', BitacoraAuditoria::class)
                ? BitacoraAuditoria::query()
                    ->with('usuario')
                    ->whereBetween('created_at', [
                        $alerta->detectada_en->copy()->subMinutes($ventana),
                        $alerta->ultima_deteccion_en->copy()->addMinute(),
                    ])
                    ->when(
                        $alerta->direccion_ip !== null || $alerta->id_usuario !== null,
                        fn ($query) => $query->where(fn ($origen) => $origen
                            ->when($alerta->direccion_ip, fn ($q, string $ip) => $q->orWhere('direccion_ip', $ip))
                            ->when($alerta->id_usuario, fn ($q, int $usuario) => $q->orWhere('id_usuario', $usuario))),
                    )
                    ->latest('id_bitacora')
                    ->limit(30)
                    ->get()
                : [],
        ]);
    }

    /**
     * Pasa la alerta a revisión o la resuelve, y lo deja en su bitácora de respuesta.
     */
    public function update(Request $request, AlertaSeguridad $alerta): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $alerta);

        $datos = $request->validate([
            'estado' => ['required', Rule::in(AlertaSeguridad::ESTADOS)],
            // Cerrar sin decir qué se hizo no deja rastro útil.
            'nota' => ['nullable', 'string', 'max:500', Rule::requiredIf($request->input('estado') === AlertaSeguridad::RESUELTA)],
        ]);

        DB::transaction(function () use ($alerta, $datos, $request): void {
            $actual = AlertaSeguridad::whereKey($alerta->id_alerta)->lockForUpdate()->firstOrFail();
            $anterior = $actual->estado;

            if (! in_array($datos['estado'], AlertaSeguridad::TRANSICIONES[$anterior], true)) {
                throw ValidationException::withMessages(['estado' => "Una alerta en estado {$anterior} no puede pasar a {$datos['estado']}."]);
            }

            $actual->update([
                'estado' => $datos['estado'],
                ...($datos['estado'] === AlertaSeguridad::RESUELTA
                    ? ['resuelta_en' => now(), 'resuelta_por' => $request->user()->id_usuario]
                    : []),
            ]);
            $actual->seguimientos()->create([
                'id_usuario' => $request->user()->id_usuario,
                'estado_anterior' => $anterior,
                'estado_nuevo' => $datos['estado'],
                'nota' => $datos['nota'] ?? null,
            ]);

            BitacoraAuditoria::registrar('Atender', $actual, ['estado' => $anterior], ['estado' => $datos['estado'], 'nota' => $datos['nota'] ?? null]);
        });

        if ($request->expectsJson()) {
            return response()->json($alerta->refresh());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La alerta pasó a {$datos['estado']}."]);

        return back();
    }

    /**
     * Cambia el umbral, la ventana, la severidad o el encendido de una regla.
     */
    public function regla(Request $request, ReglaAlerta $regla): JsonResponse|RedirectResponse
    {
        Gate::authorize('configurar', AlertaSeguridad::class);

        $datos = $request->validate([
            'umbral' => ['required', 'integer', 'min:1', 'max:1000'],
            'ventana_minutos' => ['required', 'integer', 'min:1', 'max:1440'],
            'severidad' => ['required', Rule::in(AlertaSeguridad::SEVERIDADES)],
            'activa' => ['required', 'boolean'],
        ]);

        $anterior = $regla->only(array_keys($datos));
        $regla->update($datos);
        BitacoraAuditoria::registrar('Actualizar', $regla, $anterior, $regla->only(array_keys($datos)));

        if ($request->expectsJson()) {
            return response()->json($regla);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Regla «{$regla->nombre}» guardada."]);

        return back();
    }
}
