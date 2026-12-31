<?php

namespace App\Http\Controllers;

use App\Actions\Boletos\FirmaBoleto;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\ValidacionAbordaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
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
            'codigo_boleto' => ['required', 'string', 'max:200'],
            'estacion' => ['required', 'string', 'max:80'],
            'observacion' => ['nullable', 'string'],
        ]);
        $data['codigo_boleto'] = $this->codigoDelBoleto($request, $data['codigo_boleto']);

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
     * Acepta el contenido firmado del QR o el código escrito a mano.
     *
     * @throws ValidationException
     */
    protected function codigoDelBoleto(Request $request, string $lectura): string
    {
        if (! FirmaBoleto::esContenidoQr($lectura)) {
            $request->validate(['codigo_boleto' => ['exists:boletos,codigo_boleto']]);

            return $lectura;
        }

        $boleto = FirmaBoleto::verificar($lectura);

        if ($boleto === null) {
            Log::warning('QR de boleto alterado o falso en el abordaje.', ['id_usuario' => $request->user()->id_usuario]);

            throw ValidationException::withMessages(['codigo_boleto' => 'El código QR fue alterado o no es auténtico.']);
        }

        return $boleto->codigo_boleto;
    }

    /**
     * Obtiene el motivo por el cual el boleto no puede abordar, o null cuando sí puede.
     */
    protected function motivoRechazo(Boleto $boleto): ?string
    {
        $viaje = $boleto->reserva->viaje;
        // Las fechas se guardan en UTC: el día que cuenta es el de Ecuador.
        $zona = config('ferrocarril.zona_horaria');
        $salida = $viaje->fecha_hora_salida->setTimezone($zona);

        return match (true) {
            ! $boleto->estaVigente() => "El boleto está en estado {$boleto->estado_boleto}.",
            $viaje->estado_viaje === 'Cancelado' => 'El viaje fue cancelado.',
            $viaje->estado_viaje === 'Suspendido' => 'El viaje está suspendido.',
            ! $salida->isSameDay(now($zona)) => "El boleto corresponde al viaje del {$salida->format('Y-m-d H:i')}.",
            default => null,
        };
    }
}
