<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
     * Muestra el formulario para reservar asientos en un viaje programado.
     */
    public function create(): InertiaResponse
    {
        Gate::authorize('create', Reserva::class);

        return Inertia::render('reservas/Create', [
            'viajes' => Viaje::with('ruta')
                ->whereRelation('ruta', 'estado_ruta', 'Activa')
                ->where('estado_viaje', 'Programado')
                ->where('fecha_hora_salida', '>', now())
                ->where('asientos_disponibles', '>', 0)
                ->orderBy('fecha_hora_salida')
                ->get(),
            'tiposPasajero' => Tarifa::TIPOS_PASAJERO,
            'maxPasajeros' => 10,
        ]);
    }

    /**
     * Muestra la reserva indicada con sus pasajeros, boletos y pagos.
     */
    public function show(Request $request, Reserva $reserva): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $reserva);

        $reserva->load(['viaje.ruta', 'pasajeros', 'boletos', 'pagos', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($reserva);
        }

        return Inertia::render('reservas/Show', [
            'reserva' => $reserva,
            'puedeCancelar' => $request->user()->can('update', $reserva)
                && $reserva->estado_reserva !== 'Cancelada'
                && $reserva->viaje->fecha_hora_salida->isFuture(),
        ]);
    }

    /**
     * Reserva asientos en un viaje para los pasajeros indicados.
     *
     * Cada pasajero se cotiza con la tarifa vigente para su tipo en la fecha del viaje
     * y recibe un boleto pendiente que se emite una vez pagada la reserva.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Reserva::class);

        $data = $request->validate([
            'id_viaje' => ['required', 'integer', 'exists:viajes,id_viaje'],
            'pasajeros' => ['required', 'array', 'min:1', 'max:10'],
            'pasajeros.*.nombre' => ['required', 'string', 'max:60'],
            'pasajeros.*.apellido' => ['required', 'string', 'max:60'],
            'pasajeros.*.identificacion' => ['required', 'string', 'max:20', 'distinct'],
            'pasajeros.*.fecha_nacimiento' => ['nullable', 'date', 'before:today'],
            'pasajeros.*.tipo_pasajero' => ['required', Rule::in(Tarifa::TIPOS_PASAJERO)],
        ]);

        $reserva = DB::transaction(function () use ($data, $request): Reserva {
            $viaje = Viaje::whereKey($data['id_viaje'])->lockForUpdate()->firstOrFail();
            $cantidad = count($data['pasajeros']);

            if (! $viaje->aceptaReservas()) {
                throw ValidationException::withMessages(['id_viaje' => 'El viaje no admite reservas.']);
            }

            if ($viaje->asientos_disponibles < $cantidad) {
                throw ValidationException::withMessages([
                    'pasajeros' => "Solo quedan {$viaje->asientos_disponibles} asientos disponibles.",
                ]);
            }

            $cotizaciones = $this->cotizacionesPara($viaje, $data['pasajeros']);

            $reserva = Reserva::create([
                'id_usuario' => $request->user()->id_usuario,
                'id_viaje' => $viaje->id_viaje,
                'codigo_reserva' => Reserva::generarCodigo(),
                'cantidad_pasajeros' => $cantidad,
                'monto_total' => $this->calcularMontoTotal($data['pasajeros'], $cotizaciones),
                'estado_reserva' => 'Pendiente',
                'fecha_expiracion' => now()->addMinutes(Reserva::MINUTOS_EXPIRACION),
            ]);

            foreach ($data['pasajeros'] as $datosPasajero) {
                $pasajero = $reserva->pasajeros()->create($datosPasajero);
                $cotizacion = $cotizaciones[$datosPasajero['tipo_pasajero']];

                $reserva->boletos()->create([
                    'id_pasajero' => $pasajero->id_pasajero,
                    'id_tarifa' => $cotizacion['tarifa']->id_tarifa,
                    'codigo_boleto' => Boleto::generarCodigo(),
                    'precio' => $cotizacion['precio'],
                    'porcentaje_descuento' => $cotizacion['porcentaje'],
                    'estado_boleto' => 'Pendiente',
                ]);
            }

            $viaje->asignarAsientos($reserva->boletos()->get());

            return $reserva;
        });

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

    /**
     * Cotiza cada tipo de pasajero de la solicitud para la fecha del viaje, indexado por tipo.
     *
     * @param  array<int, array{tipo_pasajero: string}>  $pasajeros
     * @return array<string, array{tarifa: Tarifa, precio_base: string, porcentaje: string, precio: string, centavos: int}>
     *
     * @throws ValidationException
     */
    protected function cotizacionesPara(Viaje $viaje, array $pasajeros): array
    {
        $cotizaciones = [];

        foreach ($pasajeros as $indice => ['tipo_pasajero' => $tipo]) {
            $cotizaciones[$tipo] ??= Tarifa::cotizar($viaje->id_ruta, $tipo, $viaje->fecha_hora_salida)
                ?? throw ValidationException::withMessages([
                    "pasajeros.{$indice}.tipo_pasajero" => "No existe una tarifa vigente para el tipo de pasajero {$tipo}.",
                ]);
        }

        return $cotizaciones;
    }

    /**
     * Suma en centavos el precio de todos los pasajeros.
     *
     * @param  array<int, array{tipo_pasajero: string}>  $pasajeros
     * @param  array<string, array{centavos: int}>  $cotizaciones
     */
    protected function calcularMontoTotal(array $pasajeros, array $cotizaciones): string
    {
        return Tarifa::desdeCentesimas(array_sum(array_map(
            fn (array $pasajero): int => $cotizaciones[$pasajero['tipo_pasajero']]['centavos'],
            $pasajeros,
        )));
    }
}
