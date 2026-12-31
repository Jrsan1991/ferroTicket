<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\Pasarela;
use App\Actions\Reservas\BloquearAsientos;
use App\Actions\Reservas\CalcularImportes;
use App\Actions\Reservas\CrearOrden;
use App\Actions\Reservas\DatosDeCompra;
use App\Actions\Reservas\LiberarVencidas;
use App\Actions\Reservas\SolicitudUnica;
use App\Models\BitacoraAuditoria;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Tarifa;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Compra en línea, con o sin cuenta: elegir asientos, registrar pasajeros y confirmar la orden.
 *
 * El comprador se identifica por un token guardado en su sesión, que agrupa sus asientos retenidos.
 */
class CompraController extends Controller
{
    /**
     * Muestra el asistente de compra de un viaje.
     */
    public function show(
        Request $request,
        Viaje $viaje,
        LiberarVencidas $liberarVencidas,
        Pasarela $pasarela,
    ): InertiaResponse|RedirectResponse {
        $liberarVencidas($viaje->id_viaje);
        $viaje->load('ruta');

        if (! $viaje->aceptaReservas()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Ese viaje ya no admite compras.']);

            return to_route('home');
        }

        $token = $this->token($request);
        $usuario = $request->user();

        return Inertia::render('compra/Show', [
            'viaje' => [
                'id_viaje' => $viaje->id_viaje,
                'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                'fecha_hora_llegada' => $viaje->fecha_hora_llegada?->toIso8601String(),
                'ruta' => $viaje->ruta->only(['nombre', 'estacion_origen', 'estacion_destino']),
            ],
            'vagones' => fn (): array => $viaje->mapaDeAsientos($token),
            'bloqueo' => fn (): ?array => $this->bloqueo($viaje, $token),
            'tarifas' => Tarifa::categoriasALaVenta($viaje->id_ruta, $viaje->fecha_hora_salida),
            'porcentajeImpuesto' => (float) config('ferrocarril.porcentaje_iva'),
            'maxPasajeros' => $this->maximoPasajeros($request),
            'minutosBloqueo' => (int) config('ferrocarril.minutos_bloqueo'),
            'categoriasConRespaldo' => config('ferrocarril.categorias_con_respaldo'),
            'pagoEnLinea' => $pasarela->disponible(),
            'comprador' => $usuario === null ? null : [
                'nombre' => $usuario->name,
                'correo' => $usuario->email,
                'telefono' => $usuario->telefono,
                'consentimientoPendiente' => ! $usuario->haAceptadoPolitica(),
            ],
        ]);
    }

    /**
     * Retiene los asientos elegidos durante unos minutos.
     */
    public function bloquear(Request $request, Viaje $viaje, BloquearAsientos $bloquearAsientos): JsonResponse|RedirectResponse
    {
        $datos = $request->validate([
            'asientos' => ['required', 'array', 'list', 'min:1', 'max:'.$this->maximoPasajeros($request)],
            'asientos.*' => ['integer', 'distinct'],
        ]);
        $token = $this->token($request);

        $bloquearAsientos(
            $viaje,
            array_map(intval(...), $datos['asientos']),
            $token,
            $request->user()?->id_usuario,
            $request->ip(),
        );

        if ($request->expectsJson()) {
            return response()->json($this->bloqueo($viaje, $token), 201);
        }

        return back();
    }

    /**
     * Suelta los asientos que el comprador tenía retenidos en el viaje.
     */
    public function liberar(Request $request, Viaje $viaje): JsonResponse|RedirectResponse
    {
        ReservaTemporal::query()
            ->where('token', $this->token($request))
            ->where('id_viaje', $viaje->id_viaje)
            ->delete();

        if ($request->expectsJson()) {
            return response()->json(status: 204);
        }

        return back();
    }

    /**
     * Calcula el resumen de la orden antes de crearla, validando a cada pasajero.
     */
    public function cotizar(
        Request $request,
        Viaje $viaje,
        DatosDeCompra $datosDeCompra,
        CalcularImportes $calcularImportes,
    ): JsonResponse {
        $datos = $request->validate($datosDeCompra->reglasPasajeros($this->maximoPasajeros($request)));
        $datosDeCompra->comprobarElegibilidad($viaje, $datos['pasajeros'], exigirRespaldo: false);

        return response()->json($calcularImportes($viaje, array_column($datos['pasajeros'], 'tipo_pasajero')));
    }

    /**
     * Crea la orden con los asientos retenidos, uno por pasajero.
     *
     * Enviar dos veces el mismo formulario devuelve la misma orden.
     */
    public function store(
        Request $request,
        Viaje $viaje,
        DatosDeCompra $datosDeCompra,
        CrearOrden $crearOrden,
        Pasarela $pasarela,
    ): JsonResponse|RedirectResponse {
        $huella = SolicitudUnica::huella(
            $request->input('clave_idempotencia'),
            "compra|{$this->token($request)}|{$viaje->id_viaje}",
            (array) $request->input('pasajeros.*.identificacion'),
        );

        return SolicitudUnica::enTurno($huella, function () use ($request, $viaje, $datosDeCompra, $crearOrden, $pasarela, $huella) {
            $previa = SolicitudUnica::previa($huella);

            return $previa !== null
                ? $this->respuesta($request, $previa)
                : $this->crear($request, $viaje, $datosDeCompra, $crearOrden, $pasarela, $huella);
        });
    }

    protected function crear(
        Request $request,
        Viaje $viaje,
        DatosDeCompra $datosDeCompra,
        CrearOrden $crearOrden,
        Pasarela $pasarela,
        ?string $huella,
    ): JsonResponse|RedirectResponse {
        $usuario = $request->user();
        $pideConsentimiento = $usuario === null || ! $usuario->haAceptadoPolitica();

        $datos = $request->validate([
            ...$datosDeCompra->reglasPasajeros($this->maximoPasajeros($request)),
            'contacto.nombre' => ['required', 'string', 'max:120'],
            'contacto.correo' => ['required', 'string', 'email', 'max:150'],
            'contacto.telefono' => ['nullable', 'string', 'max:20'],
            'acepta_politica' => $pideConsentimiento ? ['accepted'] : ['nullable'],
        ]);
        $datosDeCompra->comprobarElegibilidad($viaje, $datos['pasajeros']);

        $token = $this->token($request);
        $asientos = $this->retenidos($viaje, $token)->pluck('id_asiento')->all();

        if (count($asientos) !== count($datos['pasajeros'])) {
            throw ValidationException::withMessages([
                'asientos' => $asientos === []
                    ? 'Tu retención de asientos venció. Vuelve a elegirlos.'
                    : 'El número de pasajeros no coincide con el de asientos retenidos.',
            ]);
        }

        if ($usuario !== null && $pideConsentimiento) {
            $usuario->registrarConsentimiento($request);
        }

        $reserva = $crearOrden($viaje, $datos['pasajeros'], [
            'id_usuario' => $usuario?->id_usuario,
            'canal' => $usuario?->esAgencia() ? 'Agencia' : 'Web',
            'clave_idempotencia' => $huella,
            'nombre_contacto' => $datos['contacto']['nombre'],
            'correo_contacto' => $datos['contacto']['correo'],
            'telefono_contacto' => $datos['contacto']['telefono'] ?? null,
            ...($usuario !== null ? [] : [
                'version_politica' => config('lopdp.version'),
                'politica_aceptada_en' => now(),
                'ip_consentimiento' => $request->ip(),
            ]),
        ], $asientos, $token);

        BitacoraAuditoria::registrar('Crear', $reserva, valoresNuevos: $reserva->toArray());

        $limite = CarbonImmutable::parse($reserva->fecha_expiracion)
            ->setTimezone(config('ferrocarril.zona_horaria'))
            ->format('H:i');
        $donde = $pasarela->disponible() ? 'en línea o en la taquilla' : 'en la taquilla';
        $mensaje = "Tu orden {$reserva->codigo_reserva} quedó registrada. Paga {$donde} antes de las {$limite} o los asientos volverán a la venta.";

        if ($usuario === null) {
            $reserva->notificarTitular('Orden registrada', $mensaje, ["Total a pagar: \${$reserva->monto_total}"]);
        }

        return $this->respuesta($request, $reserva, $mensaje);
    }

    /**
     * Lleva al comprador a su orden, recién creada o creada por un envío anterior.
     */
    protected function respuesta(Request $request, Reserva $reserva, ?string $mensaje = null): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(
                $reserva->load(['viaje.ruta', 'pasajeros', 'boletos']),
                $reserva->wasRecentlyCreated ? 201 : 200,
            );
        }

        if ($mensaje !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);
        }

        return $reserva->id_usuario === null
            ? redirect()->to($reserva->urlInvitado())
            : to_route('reservas.show', $reserva);
    }

    /**
     * Token que agrupa las retenciones de este navegador.
     */
    protected function token(Request $request): string
    {
        $token = $request->session()->get('token_bloqueo');

        if (! is_string($token)) {
            $token = Str::random(40);
            $request->session()->put('token_bloqueo', $token);
        }

        return $token;
    }

    protected function maximoPasajeros(Request $request): int
    {
        return $request->user()?->maximoPasajeros() ?? (int) config('ferrocarril.max_pasajeros');
    }

    /**
     * Retenciones vigentes del comprador en el viaje, en orden de vagón y asiento.
     *
     * @return Collection<int, ReservaTemporal>
     */
    protected function retenidos(Viaje $viaje, string $token): Collection
    {
        return ReservaTemporal::query()
            ->vigentes()
            ->where('token', $token)
            ->where('id_viaje', $viaje->id_viaje)
            ->with('asiento.vagon')
            ->get()
            ->sortBy([
                fn (ReservaTemporal $a, ReservaTemporal $b) => $a->asiento->vagon->numero <=> $b->asiento->vagon->numero,
                fn (ReservaTemporal $a, ReservaTemporal $b) => $a->asiento->numero <=> $b->asiento->numero,
            ])
            ->values();
    }

    /**
     * Describe la retención en curso, con los segundos que le quedan según el servidor.
     *
     * @return array{expira_en: string, segundos: int, asientos: array<int, array{id_asiento: int, vagon: int, numero: int}>}|null
     */
    protected function bloqueo(Viaje $viaje, string $token): ?array
    {
        $retenidos = $this->retenidos($viaje, $token);

        if ($retenidos->isEmpty()) {
            return null;
        }

        $expira = CarbonImmutable::parse($retenidos->min('expira_en'));

        return [
            'expira_en' => $expira->toIso8601String(),
            'segundos' => max(0, $expira->getTimestamp() - now()->getTimestamp()),
            'asientos' => $retenidos->map(fn (ReservaTemporal $retencion): array => [
                'id_asiento' => $retencion->id_asiento,
                'vagon' => $retencion->asiento->vagon->numero,
                'numero' => $retencion->asiento->numero,
            ])->all(),
        ];
    }
}
