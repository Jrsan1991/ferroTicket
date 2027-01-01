<?php

namespace App\Http\Controllers;

use App\Actions\Abordaje\AbordarBoleto;
use App\Actions\Boletos\FirmaBoleto;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\Boleto;
use App\Models\ValidacionAbordaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        $validacion->load(['boleto.pasajero', 'boleto.reserva.viaje.ruta', 'boleto.viaje.ruta', 'usuario']);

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
    public function store(Request $request, AbordarBoleto $abordar): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', ValidacionAbordaje::class);

        $data = $request->validate([
            'codigo_boleto' => ['required', 'string', 'max:200'],
            'estacion' => ['required', 'string', 'max:80'],
            'observacion' => ['nullable', 'string', 'max:255'],
            // La salida que se está embarcando: rechaza boletos de otro horario.
            'id_viaje' => ['nullable', 'integer', 'exists:viajes,id_viaje'],
            // Identifican la lectura del escáner, por si tiene que reenviarla.
            'id_local' => ['nullable', 'string', 'max:64'],
            'id_dispositivo' => ['nullable', 'string', 'max:64'],
        ]);
        $data['codigo_boleto'] = $this->codigoDelBoleto($request, $data['codigo_boleto']);

        $validacion = $abordar(
            Boleto::where('codigo_boleto', $data['codigo_boleto'])->firstOrFail(),
            $request->user(),
            $data['estacion'],
            observacion: $data['observacion'] ?? null,
            idViaje: isset($data['id_viaje']) ? (int) $data['id_viaje'] : null,
            idDispositivo: $data['id_dispositivo'] ?? null,
            idLocal: $data['id_local'] ?? null,
        );

        if ($request->expectsJson()) {
            $validacion->load('boleto.pasajero', 'boleto.asiento.vagon');
            $validacion->setAttribute('veredicto', match (true) {
                $validacion->resultado === 'Aprobado' => 'valido',
                $validacion->boleto->estado_boleto === 'Usado' => 'usado',
                default => 'invalido',
            });

            return response()->json($validacion, 201);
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
            app(DetectorAnomalias::class)->qrFraudulento($request->user()->id_usuario, $request->string('id_dispositivo')->value() ?: null);

            throw ValidationException::withMessages(['codigo_boleto' => 'El código QR fue alterado o no es auténtico.']);
        }

        return $boleto->codigo_boleto;
    }
}
