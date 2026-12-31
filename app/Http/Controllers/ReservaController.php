<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\EstadoDeCompra;
use App\Actions\Reservas\ActualizarPasajeros;
use App\Actions\Reservas\CrearOrden;
use App\Actions\Reservas\DatosDeCompra;
use App\Actions\Reservas\LiberarVencidas;
use App\Models\BitacoraAuditoria;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReservaController extends Controller
{
    /**
     * Muestra un listado de las reservas, de la más reciente a la más antigua.
     *
     * Los usuarios sin el permiso reservas.ver solo obtienen sus propias reservas.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Reserva::class);

        $usuario = $request->user();

        $reservas = Reserva::with(['viaje.ruta', 'pasajeros', 'usuario'])
            ->unless($usuario->tienePermiso('reservas.ver'), fn ($query) => $query->where('id_usuario', $usuario->id_usuario))
            ->latest()
            ->get();

        if ($request->expectsJson()) {
            return response()->json($reservas);
        }

        return Inertia::render('reservas/Index', [
            'reservas' => $reservas,
            'puedeVerTodas' => $usuario->tienePermiso('reservas.ver'),
        ]);
    }

    /**
     * Muestra los viajes a la venta para iniciar una reserva.
     */
    public function create(Request $request, LiberarVencidas $liberarVencidas): InertiaResponse
    {
        Gate::authorize('create', Reserva::class);

        $liberarVencidas();

        return Inertia::render('reservas/Create', [
            'viajes' => Viaje::with('ruta')
                ->conCuposLibres()
                ->whereRelation('ruta', 'estado_ruta', 'Activa')
                ->where('estado_viaje', 'Programado')
                ->where('fecha_hora_salida', '>', now())
                ->where('asientos_disponibles', '>', 0)
                ->orderBy('fecha_hora_salida')
                ->get(),
        ]);
    }

    /**
     * Muestra la reserva indicada con sus pasajeros, boletos y pagos.
     */
    public function show(
        Request $request,
        Reserva $reserva,
        LiberarVencidas $liberarVencidas,
        EstadoDeCompra $estadoDeCompra,
    ): JsonResponse|InertiaResponse {
        Gate::authorize('view', $reserva);

        // Si el plazo acaba de vencer, la página ya la muestra cancelada y ofrece elegir de nuevo.
        $liberarVencidas($reserva->id_viaje);
        $reserva->refresh()->load(['viaje.ruta', 'pasajeros', 'boletos.asiento.vagon', 'pagos', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($reserva);
        }

        $puedeCorregir = $request->user()->can('update', $reserva) && $reserva->admiteCambios();

        $usuario = $request->user();
        $esTitular = $reserva->id_usuario === $usuario->id_usuario;

        return Inertia::render('reservas/Show', [
            'reserva' => $reserva,
            'compra' => $estadoDeCompra(
                $reserva,
                invitado: false,
                puedePagar: $esTitular,
                verBoletos: $esTitular || $usuario->tienePermiso('boletos.ver'),
                verFactura: $esTitular || $usuario->tienePermiso('pagos.ver'),
            ),
            'puedeCancelar' => $request->user()->can('update', $reserva)
                && $reserva->estado_reserva !== 'Cancelada'
                && $reserva->viaje->fecha_hora_salida->isFuture(),
            'puedeCorregir' => $puedeCorregir,
            'segundosParaPagar' => $reserva->estaPendiente() && $reserva->fecha_expiracion !== null
                ? max(0, $reserva->fecha_expiracion->getTimestamp() - now()->getTimestamp())
                : null,
            'tarifas' => $puedeCorregir
                ? Tarifa::categoriasALaVenta($reserva->viaje->id_ruta, $reserva->viaje->fecha_hora_salida)
                : [],
            // Quien administra reservas revisa el documento en persona.
            'categoriasConRespaldo' => $request->user()->tienePermiso('reservas.editar')
                ? []
                : config('ferrocarril.categorias_con_respaldo'),
        ]);
    }

    /**
     * Reserva asientos en un viaje para los pasajeros indicados.
     *
     * Cada pasajero se cotiza con la tarifa vigente para su categoría en la fecha del viaje
     * y recibe un boleto pendiente que se emite una vez pagada la reserva. Los asientos se
     * asignan automáticamente; para elegirlos se usa el asistente de compra.
     */
    public function store(Request $request, DatosDeCompra $datosDeCompra, CrearOrden $crearOrden): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Reserva::class);

        $usuario = $request->user();
        $data = $request->validate([
            'id_viaje' => ['required', 'integer', 'exists:viajes,id_viaje'],
            ...$datosDeCompra->reglasPasajeros($usuario->maximoPasajeros()),
        ]);

        $viaje = Viaje::findOrFail($request->integer('id_viaje'));
        $datosDeCompra->comprobarElegibilidad($viaje, $data['pasajeros']);

        $reserva = $crearOrden($viaje, $data['pasajeros'], [
            'id_usuario' => $usuario->id_usuario,
            'canal' => $usuario->esAgencia() ? 'Agencia' : 'Web',
            'nombre_contacto' => $usuario->name,
            'correo_contacto' => $usuario->email,
            'telefono_contacto' => $usuario->telefono,
        ]);

        BitacoraAuditoria::registrar('Crear', $reserva, valoresNuevos: $reserva->toArray());

        if ($request->expectsJson()) {
            return response()->json($reserva->load(['viaje.ruta', 'pasajeros', 'boletos']), 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "La reserva {$reserva->codigo_reserva} fue creada. Tienes ".Reserva::MINUTOS_EXPIRACION.' minutos para pagarla.',
        ]);

        return to_route('reservas.show', $reserva);
    }

    /**
     * Corrige o quita pasajeros de una reserva todavía sin pagos y recalcula sus importes.
     */
    public function actualizarPasajeros(
        Request $request,
        Reserva $reserva,
        ActualizarPasajeros $actualizar,
        DatosDeCompra $datosDeCompra,
    ): JsonResponse|RedirectResponse {
        Gate::authorize('update', $reserva);

        $data = $request->validate($datosDeCompra->reglasEdicion($reserva->cantidad_pasajeros));
        $anterior = $reserva->only(['cantidad_pasajeros', 'monto_total']);
        $reserva = $actualizar($reserva, $data['pasajeros'], exigirRespaldo: ! $request->user()->tienePermiso('reservas.editar'));

        BitacoraAuditoria::registrar('Actualizar', $reserva, $anterior, $reserva->only(['cantidad_pasajeros', 'monto_total']));

        if ($request->expectsJson()) {
            return response()->json($reserva->load(['pasajeros', 'boletos']));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "La reserva fue actualizada. Total: \${$reserva->monto_total}."]);

        return back();
    }

    /**
     * Actualiza la reserva indicada.
     *
     * El único cambio permitido es cancelarla, lo que anula sus boletos y libera sus asientos.
     */
    public function update(Request $request, Reserva $reserva): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $reserva);

        $request->validate([
            'estado_reserva' => ['required', Rule::in(['Cancelada'])],
        ]);

        $conflicto = match (true) {
            $reserva->estado_reserva === 'Cancelada' => 'La reserva ya está cancelada',
            $reserva->tieneCobroEnCurso() => 'Hay un pago en línea en curso para esta reserva',
            $reserva->viaje->fecha_hora_salida->isPast() => 'No se puede cancelar la reserva de un viaje que ya partió',
            default => null,
        };

        if ($conflicto !== null) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $conflicto], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$conflicto}."]);

            return back();
        }

        $anterior = $reserva->estado_reserva;
        $reserva->cancelar();

        BitacoraAuditoria::registrar('Cancelar', $reserva, ['estado_reserva' => $anterior], ['estado_reserva' => 'Cancelada']);

        if ($request->expectsJson()) {
            return response()->json($reserva->load(['viaje.ruta', 'pasajeros', 'boletos']));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "La reserva {$reserva->codigo_reserva} fue cancelada correctamente.",
        ]);

        return back();
    }
}
