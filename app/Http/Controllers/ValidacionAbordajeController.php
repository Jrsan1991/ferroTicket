<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\ValidacionAbordaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ValidacionAbordajeController extends Controller
{
    /**
     * Muestra un listado de las validaciones de abordaje, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', ValidacionAbordaje::class);

        $validaciones = ValidacionAbordaje::with(['boleto.pasajero', 'usuario'])->latest('fecha_hora_validacion')->get();

        if ($request->expectsJson()) {
            return response()->json($validaciones);
        }

        return Inertia::render('validaciones/Index', [
            'validaciones' => $validaciones,
            'puedeRegistrar' => $request->user()->can('create', ValidacionAbordaje::class),
        ]);
    }

    /**
     * Muestra la validación de abordaje indicada.
     */
    public function show(Request $request, ValidacionAbordaje $validacion): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $validacion);

        $validacion->load(['boleto.pasajero', 'boleto.reserva.viaje.ruta', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($validacion);
        }

        return Inertia::render('validaciones/Show', ['validacion' => $validacion]);
    }

    /**
     * Valida un boleto escaneado al abordar.
     *
     * Cada escaneo queda registrado; uno aprobado marca el boleto como usado para evitar que aborde dos veces.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', ValidacionAbordaje::class);

        $data = $request->validate([
            'codigo_boleto' => ['required', 'string', 'exists:boletos,codigo_boleto'],
            'estacion' => ['required', 'string', 'max:80'],
            'observacion' => ['nullable', 'string'],
        ]);

        $validacion = DB::transaction(function () use ($data, $request): ValidacionAbordaje {
            $boleto = Boleto::where('codigo_boleto', $data['codigo_boleto'])->lockForUpdate()->firstOrFail();
            $motivoRechazo = $this->motivoRechazo($boleto);

            if ($motivoRechazo === null) {
                $boleto->marcarUsado();
            }

            return $boleto->validaciones()->create([
                'id_usuario' => $request->user()->id_usuario,
                'estacion' => $data['estacion'],
                'resultado' => $motivoRechazo === null ? 'Aprobado' : 'Rechazado',
                'observacion' => $motivoRechazo ?? $data['observacion'] ?? null,
                'fecha_hora_validacion' => now(),
            ]);
        });

        BitacoraAuditoria::registrar('Validar', $validacion, valoresNuevos: $validacion->toArray());

        if ($request->expectsJson()) {
            return response()->json($validacion->load('boleto.pasajero'), 201);
        }

        $aprobada = $validacion->resultado === 'Aprobado';

        Inertia::flash('toast', [
            'type' => $aprobada ? 'success' : 'error',
            'message' => $aprobada
                ? 'Abordaje aprobado: el boleto fue marcado como usado.'
                : "Abordaje rechazado: {$validacion->observacion}",
        ]);

        return back();
    }

    /**
     * Obtiene el motivo por el cual el boleto no puede abordar, o null cuando sí puede.
     */
    protected function motivoRechazo(Boleto $boleto): ?string
    {
        $viaje = $boleto->reserva->viaje;

        return match (true) {
            ! $boleto->estaVigente() => "El boleto está en estado {$boleto->estado_boleto}.",
            $viaje->estado_viaje === 'Cancelado' => 'El viaje fue cancelado.',
            $viaje->estado_viaje === 'Suspendido' => 'El viaje está suspendido.',
            ! $viaje->fecha_hora_salida->isToday() => "El boleto corresponde al viaje del {$viaje->fecha_hora_salida->format('Y-m-d H:i')}.",
            default => null,
        };
    }
}
