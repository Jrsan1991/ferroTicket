<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReservaController extends Controller
{
    /**
     * Display a listing of the reservations, newest first.
     *
     * Users without the reservas.ver permission only get their own reservations.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Reserva::class);

        $usuario = $request->user();

        return response()->json(
            Reserva::with(['viaje.ruta', 'pasajeros'])
                ->unless($usuario->tienePermiso('reservas.ver'), fn ($query) => $query->where('id_usuario', $usuario->id_usuario))
                ->latest()
                ->get()
        );
    }

    /**
     * Display the given reservation with its passengers, tickets and payments.
     */
    public function show(Reserva $reserva): JsonResponse
    {
        Gate::authorize('view', $reserva);

        return response()->json($reserva->load(['viaje.ruta', 'pasajeros', 'boletos', 'pagos']));
    }

    /**
     * Reserve seats on a trip for the given passengers.
     *
     * Each passenger is priced with the fare valid for their type on the trip date,
     * and receives a pending ticket that is issued once the reservation is paid.
     */
    public function store(Request $request): JsonResponse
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

            $tarifas = $this->tarifasPara($viaje, $data['pasajeros']);

            $reserva = Reserva::create([
                'id_usuario' => $request->user()->id_usuario,
                'id_viaje' => $viaje->id_viaje,
                'codigo_reserva' => Reserva::generarCodigo(),
                'cantidad_pasajeros' => $cantidad,
                'monto_total' => $this->calcularMontoTotal($data['pasajeros'], $tarifas),
                'estado_reserva' => 'Pendiente',
                'fecha_expiracion' => now()->addMinutes(Reserva::MINUTOS_EXPIRACION),
            ]);

            foreach ($data['pasajeros'] as $datosPasajero) {
                $pasajero = $reserva->pasajeros()->create($datosPasajero);
                $tarifa = $tarifas[$datosPasajero['tipo_pasajero']];

                $reserva->boletos()->create([
                    'id_pasajero' => $pasajero->id_pasajero,
                    'id_tarifa' => $tarifa->id_tarifa,
                    'codigo_boleto' => Boleto::generarCodigo(),
                    'precio' => $tarifa->precio,
                    'estado_boleto' => 'Pendiente',
                ]);
            }

            $viaje->decrement('asientos_disponibles', $cantidad);

            return $reserva;
        });

        BitacoraAuditoria::registrar('Crear', $reserva, valoresNuevos: $reserva->toArray());

        return response()->json($reserva->load(['viaje.ruta', 'pasajeros', 'boletos']), 201);
    }

    /**
     * Update the given reservation.
     *
     * The only allowed change is cancelling it, which voids its tickets and releases its seats.
     */
    public function update(Request $request, Reserva $reserva): JsonResponse
    {
        Gate::authorize('update', $reserva);

        $request->validate([
            'estado_reserva' => ['required', Rule::in(['Cancelada'])],
        ]);

        if ($reserva->estado_reserva === 'Cancelada') {
            return response()->json(['mensaje' => 'La reserva ya está cancelada'], 409);
        }

        if ($reserva->viaje->fecha_hora_salida->isPast()) {
            return response()->json(['mensaje' => 'No se puede cancelar la reserva de un viaje que ya partió'], 409);
        }

        $anterior = $reserva->estado_reserva;
        $reserva->cancelar();

        BitacoraAuditoria::registrar('Cancelar', $reserva, ['estado_reserva' => $anterior], ['estado_reserva' => 'Cancelada']);

        return response()->json($reserva->load(['viaje.ruta', 'pasajeros', 'boletos']));
    }

    /**
     * Find the valid fare for every passenger type in the request, keyed by type.
     *
     * @param  array<int, array{tipo_pasajero: string}>  $pasajeros
     * @return array<string, Tarifa>
     *
     * @throws ValidationException
     */
    protected function tarifasPara(Viaje $viaje, array $pasajeros): array
    {
        $tarifas = [];

        foreach ($pasajeros as $indice => ['tipo_pasajero' => $tipo]) {
            $tarifas[$tipo] ??= Tarifa::vigentePara($viaje->id_ruta, $tipo, $viaje->fecha_hora_salida)
                ?? throw ValidationException::withMessages([
                    "pasajeros.{$indice}.tipo_pasajero" => "No existe una tarifa vigente para el tipo de pasajero {$tipo}.",
                ]);
        }

        return $tarifas;
    }

    /**
     * Calculate the total amount for the given passengers using their resolved fares.
     *
     * @param  array<int, array{tipo_pasajero: string}>  $pasajeros
     * @param  array<string, Tarifa>  $tarifas
     */
    protected function calcularMontoTotal(array $pasajeros, array $tarifas): float
    {
        return array_sum(array_map(
            fn (array $pasajero): float => (float) $tarifas[$pasajero['tipo_pasajero']]->precio,
            $pasajeros,
        ));
    }
}
