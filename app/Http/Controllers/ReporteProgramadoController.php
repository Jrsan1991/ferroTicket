<?php

namespace App\Http\Controllers;

use App\Actions\Reportes\EnviarReporteProgramado;
use App\Actions\Reportes\FiltrosReporte;
use App\Http\Requests\GuardarReporteProgramadoRequest;
use App\Models\BitacoraAuditoria;
use App\Models\EjecucionReporte;
use App\Models\ReporteProgramado;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Venta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Suscripciones de reportes por correo (RF-08.3): crear, editar, pausar, enviar y consultar
 * el historial de despachos.
 */
class ReporteProgramadoController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', ReporteProgramado::class);

        $elegido = $request->integer('programado') ?: null;

        $programados = ReporteProgramado::with(['usuario', 'ultimaEjecucion'])
            ->orderByDesc('activo')
            ->orderBy('nombre')
            ->get();
        $historial = EjecucionReporte::with('programado:id_programado,nombre,formato')
            ->when($elegido, fn ($query, int $programado) => $query->where('id_programado', $programado))
            ->latest('id_ejecucion')
            ->limit(50)
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['programados' => $programados, 'historial' => $historial]);
        }

        return Inertia::render('reportes/Programados', [
            'programados' => $programados,
            'historial' => $historial,
            'elegido' => $elegido,
            'opciones' => [
                'rutas' => RutaFerroviaria::query()->orderBy('nombre')->get(['id_ruta', 'nombre']),
                'tarifas' => array_map(
                    fn (string $tipo): array => ['valor' => $tipo, 'etiqueta' => Tarifa::etiquetaTipo($tipo)],
                    Tarifa::TIPOS_PASAJERO,
                ),
                'canales' => Venta::CANALES,
                'agrupaciones' => FiltrosReporte::AGRUPACIONES,
            ],
            'correoPropio' => $request->user()->email,
            'zonaHoraria' => config('ferrocarril.zona_horaria'),
        ]);
    }

    public function store(GuardarReporteProgramadoRequest $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', ReporteProgramado::class);

        $programado = new ReporteProgramado([...$request->datos(), 'id_usuario' => $request->user()->id_usuario, 'activo' => true]);
        $programado->proximo_envio_en = $programado->siguienteEnvio(now());
        $programado->save();

        BitacoraAuditoria::registrar('Crear', $programado, valoresNuevos: $programado->toArray());

        return $this->responder($request, $programado, 'Envío programado creado.', 201);
    }

    public function update(GuardarReporteProgramadoRequest $request, ReporteProgramado $programado): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $programado);

        $anteriores = $programado->attributesToArray();
        $programado->fill($request->datos());
        // Cambiar el horario vuelve a contar desde ahora.
        $programado->proximo_envio_en = $programado->activo ? $programado->siguienteEnvio(now()) : null;
        $programado->save();

        BitacoraAuditoria::registrar('Actualizar', $programado, $anteriores, $programado->attributesToArray());

        return $this->responder($request, $programado, 'Envío programado guardado.');
    }

    /**
     * Pausa o reanuda.
     */
    public function estado(Request $request, ReporteProgramado $programado): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $programado);

        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];

        $programado->fill(['activo' => $activo]);
        $programado->proximo_envio_en = $activo ? $programado->siguienteEnvio(now()) : null;
        $programado->save();

        BitacoraAuditoria::registrar($activo ? 'Reanudar' : 'Pausar', $programado);

        return $this->responder($request, $programado, $activo ? 'Envío reanudado.' : 'Envío pausado.');
    }

    /**
     * Envía ahora mismo una corrida, sin mover el horario.
     */
    public function enviar(Request $request, ReporteProgramado $programado, EnviarReporteProgramado $enviar): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $programado);

        $ejecucion = $enviar->despachar($programado, now());

        if ($request->expectsJson()) {
            return response()->json($ejecucion);
        }

        Inertia::flash('toast', $ejecucion->estado === EjecucionReporte::ENVIADO
            ? ['type' => 'success', 'message' => 'Reporte enviado.']
            : ['type' => 'error', 'message' => "No se pudo enviar: {$ejecucion->error}"]);

        return back();
    }

    public function destroy(Request $request, ReporteProgramado $programado): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $programado);

        BitacoraAuditoria::registrar('Eliminar', $programado, valoresAnteriores: $programado->toArray());
        $programado->delete();

        if ($request->expectsJson()) {
            return response()->json(status: 204);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Envío programado eliminado.']);

        return to_route('reportes.programados.index');
    }

    protected function responder(Request $request, ReporteProgramado $programado, string $mensaje, int $estado = 200): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($programado, $estado);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }
}
