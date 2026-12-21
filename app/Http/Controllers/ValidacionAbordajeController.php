<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\ValidacionAbordaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ValidacionAbordajeController extends Controller
{
    /**
     * Muestra un listado de las validaciones de abordaje, de la más reciente a la más antigua.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', ValidacionAbordaje::class);

        return response()->json(
            ValidacionAbordaje::with(['boleto.pasajero', 'usuario'])->latest('fecha_hora_validacion')->get()
        );
    }

    /**
     * Muestra la validación de abordaje indicada.
     */
    public function show(ValidacionAbordaje $validacion): JsonResponse
    {
        Gate::authorize('view', $validacion);

        return response()->json($validacion->load(['boleto.pasajero', 'boleto.reserva.viaje', 'usuario']));
    }

    /**
     * Valida un boleto escaneado al abordar.
     *
     * Cada escaneo queda registrado; uno aprobado marca el boleto como usado para evitar que aborde dos veces.
     */
    public function store(Request $request): JsonResponse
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

        return response()->json($validacion->load('boleto.pasajero'), 201);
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
            ! $viaje->fecha_hora_salida->isToday() => "El boleto corresponde al viaje del {$viaje->fecha_hora_salida->format('Y-m-d H:i')}.",
            default => null,
        };
    }
}
