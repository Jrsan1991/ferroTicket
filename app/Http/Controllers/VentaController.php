<?php

namespace App\Http\Controllers;

use App\Actions\Facturacion\DatosFiscales;
use App\Actions\Reservas\CalcularImportes;
use App\Actions\Reservas\DatosDeCompra;
use App\Actions\Reservas\LiberarVencidas;
use App\Actions\Reservas\SolicitudUnica;
use App\Actions\Ventas\RegistrarVentaTaquilla;
use App\Models\BitacoraAuditoria;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Venta;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Taquilla: venta presencial y registro de ventas de todos los canales.
 */
class VentaController extends Controller
{
    /**
     * Medios de pago que se aceptan en la taquilla.
     *
     * @var list<string>
     */
    public const METODOS_PAGO = ['Efectivo', 'Tarjeta', 'Transferencia'];

    /**
     * Muestra las ventas de un día, por defecto el actual, con su canal, caja y responsable.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Venta::class);

        $filtros = $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'canal' => ['nullable', Rule::in(Venta::CANALES)],
        ]);

        $zona = config('ferrocarril.zona_horaria');
        $fecha = $filtros['fecha'] ?? CarbonImmutable::now($zona)->toDateString();
        $dia = CarbonImmutable::createFromFormat('Y-m-d', $fecha, $zona)->startOfDay();

        $ventas = Venta::query()
            ->with([
                'reserva:id_reserva,id_viaje,codigo_reserva,cantidad_pasajeros,nombre_contacto',
                'reserva.viaje:id_viaje,id_ruta,fecha_hora_salida',
                'reserva.viaje.ruta:id_ruta,nombre,estacion_origen,estacion_destino',
                'operador:id_usuario,nombre,apellido',
            ])
            ->whereBetween('fecha_venta', [$dia->utc(), $dia->endOfDay()->utc()])
            ->when($filtros['canal'] ?? null, fn ($query, string $canal) => $query->where('canal', $canal))
            ->latest('fecha_venta')
            ->latest('id_venta')
            ->get();

        if ($request->expectsJson()) {
            return response()->json($ventas);
        }

        return Inertia::render('ventas/Index', [
            'ventas' => $ventas,
            'filtros' => ['fecha' => $fecha, 'canal' => $filtros['canal'] ?? null],
            'canales' => Venta::CANALES,
            'puedeVender' => $request->user()->can('create', Venta::class),
        ]);
    }

    /**
     * Muestra el punto de venta.
     */
    public function create(Request $request, LiberarVencidas $liberarVencidas): InertiaResponse
    {
        Gate::authorize('create', Venta::class);

        $liberarVencidas();

        $viaje = Viaje::with('ruta')->find($request->integer('viaje'));
        $viaje = $viaje?->aceptaReservas() ? $viaje : null;

        return Inertia::render('taquilla/Index', [
            'viajes' => Viaje::query()
                ->with('ruta')
                ->conCuposLibres()
                ->whereRelation('ruta', 'estado_ruta', 'Activa')
                ->where('estado_viaje', 'Programado')
                ->where('fecha_hora_salida', '>', now())
                ->orderBy('fecha_hora_salida')
                ->limit(60)
                ->get(),
            'viajeSeleccionado' => $viaje?->id_viaje,
            'vagones' => fn (): array => $viaje?->mapaDeAsientos() ?? [],
            'tarifas' => $viaje === null ? [] : Tarifa::categoriasALaVenta($viaje->id_ruta, $viaje->fecha_hora_salida),
            'porcentajeImpuesto' => (float) config('ferrocarril.porcentaje_iva'),
            'metodosPago' => self::METODOS_PAGO,
            'caja' => $request->session()->get('caja', 'Caja 1'),
            'maxPasajeros' => $request->user()->maximoPasajeros(),
            'limiteConsumidorFinal' => (float) config('facturacion.limite_consumidor_final'),
        ]);
    }

    /**
     * Registra una venta presencial: ocupa los asientos, cobra y emite los boletos.
     *
     * Enviar dos veces el mismo formulario no cobra dos veces.
     */
    public function store(
        Request $request,
        DatosDeCompra $datosDeCompra,
        RegistrarVentaTaquilla $registrarVenta,
        DatosFiscales $datosFiscales,
        CalcularImportes $calcularImportes,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('create', Venta::class);

        $huella = SolicitudUnica::huella(
            $request->input('clave_idempotencia'),
            "taquilla|{$request->user()->id_usuario}|{$request->integer('id_viaje')}",
            (array) $request->input('pasajeros.*.identificacion'),
        );

        return SolicitudUnica::enTurno($huella, function () use ($request, $datosDeCompra, $registrarVenta, $datosFiscales, $calcularImportes, $huella) {
            $previa = SolicitudUnica::previa($huella);

            return $previa !== null
                ? $this->respuesta($request, $previa)
                : $this->vender($request, $datosDeCompra, $registrarVenta, $datosFiscales, $calcularImportes, $huella);
        });
    }

    protected function vender(
        Request $request,
        DatosDeCompra $datosDeCompra,
        RegistrarVentaTaquilla $registrarVenta,
        DatosFiscales $datosFiscales,
        CalcularImportes $calcularImportes,
        ?string $huella,
    ): JsonResponse|RedirectResponse {
        $datos = $request->validate([
            'id_viaje' => ['required', 'integer', 'exists:viajes,id_viaje'],
            ...$datosDeCompra->reglasPasajeros($request->user()->maximoPasajeros()),
            'asientos' => ['nullable', 'array', 'list'],
            'asientos.*' => ['integer', 'distinct'],
            'metodo_pago' => ['required', Rule::in(self::METODOS_PAGO)],
            'referencia_transaccion' => ['nullable', 'required_if:metodo_pago,Transferencia', 'string', 'max:80', 'unique:pagos,referencia_transaccion'],
            'caja' => ['required', 'string', 'max:30'],
            'contacto.nombre' => ['nullable', 'string', 'max:120'],
            'contacto.correo' => ['nullable', 'string', 'email', 'max:150'],
        ]);

        $viaje = Viaje::findOrFail($request->integer('id_viaje'));

        // El documento de cada descuento lo revisa en persona quien atiende la taquilla.
        $datosDeCompra->comprobarElegibilidad($viaje, $datos['pasajeros'], exigirRespaldo: false);

        // Los datos de factura son opcionales: sin ellos se propone consumidor final o el primer pasajero.
        $tipoFiscal = $request->input('fiscal.tipo_identificacion');
        $fiscal = [];

        if (is_string($tipoFiscal) && $tipoFiscal !== '') {
            $total = $calcularImportes($viaje, array_column($datos['pasajeros'], 'tipo_pasajero'))['monto_total'];
            $fiscal = $datosFiscales->atributos(
                $request->validate($datosFiscales->reglas($tipoFiscal, $total))['fiscal'],
            );
        }

        $titular = $datos['pasajeros'][0];

        $reserva = $registrarVenta(
            $viaje,
            $datos['pasajeros'],
            [
                'metodo_pago' => $datos['metodo_pago'],
                'referencia_transaccion' => $datos['referencia_transaccion'] ?? null,
                'caja' => $datos['caja'],
            ],
            $request->user(),
            [
                'nombre_contacto' => $datos['contacto']['nombre'] ?? "{$titular['nombre']} {$titular['apellido']}",
                'correo_contacto' => $datos['contacto']['correo'] ?? null,
                'clave_idempotencia' => $huella,
                ...$fiscal,
            ],
            empty($datos['asientos']) ? null : array_map(intval(...), $datos['asientos']),
        );

        $request->session()->put('caja', $datos['caja']);
        BitacoraAuditoria::registrar('Crear', $reserva, valoresNuevos: $reserva->toArray());

        return $this->respuesta($request, $reserva);
    }

    /**
     * El comprobante de la venta, recién hecha o hecha por un envío anterior.
     */
    protected function respuesta(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(
                $reserva->load(['viaje.ruta', 'pasajeros', 'boletos', 'venta']),
                $reserva->wasRecentlyCreated ? 201 : 200,
            );
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Venta {$reserva->codigo_reserva} registrada por \${$reserva->monto_total}."]);
        Inertia::flash('venta', [
            'id_reserva' => $reserva->id_reserva,
            'codigo_reserva' => $reserva->codigo_reserva,
            'monto_total' => $reserva->monto_total,
            'boletos' => $reserva->boletos()->with('asiento.vagon')->orderBy('id_boleto')->get()
                ->map(fn ($boleto): array => [
                    'id_boleto' => $boleto->id_boleto,
                    'codigo_boleto' => $boleto->codigo_boleto,
                    'vagon' => $boleto->asiento?->vagon?->numero,
                    'asiento' => $boleto->asiento?->numero,
                ])
                ->all(),
        ]);

        return to_route('taquilla', ['viaje' => $reserva->id_viaje]);
    }
}
