<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Pago;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PagoController extends Controller
{
    /**
     * Muestra un listado de los pagos, del más reciente al más antiguo.
     *
     * Los usuarios sin el permiso pagos.ver solo obtienen los pagos de sus propias reservas.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Pago::class);

        $usuario = $request->user();

        return response()->json(
            Pago::with('reserva')
                ->unless($usuario->tienePermiso('pagos.ver'), fn ($query) => $query
                    ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
                ->latest()
                ->get()
        );
    }

    /**
     * Muestra el pago indicado.
     */
    public function show(Pago $pago): JsonResponse
    {
        Gate::authorize('view', $pago);

        return response()->json($pago->load(['reserva', 'usuario']));
    }

    /**
     * Registra un pago para una reserva pendiente.
     *
     * Un pago aprobado que cubra el saldo pendiente confirma la reserva.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Pago::class);

        $data = $request->validate([
            'id_reserva' => ['required', 'integer', 'exists:reservas,id_reserva'],
            'monto' => ['required', 'numeric', 'gt:0'],
            'metodo_pago' => ['required', Rule::in(['Efectivo', 'Tarjeta', 'Transferencia'])],
            'referencia_transaccion' => ['nullable', 'string', 'max:80', 'unique:pagos,referencia_transaccion'],
            'estado_pago' => ['sometimes', 'required', Rule::in(['Pendiente', 'Aprobado'])],
        ]);

        $pago = DB::transaction(function () use ($data, $request): Pago {
            $reserva = Reserva::whereKey($data['id_reserva'])->lockForUpdate()->firstOrFail();

            $this->validarReservaPagable($reserva, (float) $data['monto']);

            $pago = $reserva->pagos()->create([
                ...collect($data)->except('estado_pago')->all(),
                'id_usuario' => $request->user()->id_usuario,
                'estado_pago' => 'Pendiente',
            ]);

            if (($data['estado_pago'] ?? 'Aprobado') === 'Aprobado') {
                $pago->aprobar();
            }

            return $pago;
        });

        BitacoraAuditoria::registrar('Crear', $pago, valoresNuevos: $pago->toArray());

        return response()->json($pago->load('reserva'), 201);
    }

    /**
     * Aprueba o rechaza un pago pendiente.
     */
    public function update(Request $request, Pago $pago): JsonResponse
    {
        Gate::authorize('update', $pago);

        $data = $request->validate([
            'estado_pago' => ['required', Rule::in(['Aprobado', 'Rechazado'])],
        ]);

        if (! $pago->estaPendiente()) {
            return response()->json(['mensaje' => 'Solo se pueden modificar pagos pendientes'], 409);
        }

        DB::transaction(function () use ($data, $pago): void {
            if ($data['estado_pago'] === 'Rechazado') {
                $pago->rechazar();

                return;
            }

            $this->validarReservaPagable(Reserva::lockForUpdate()->findOrFail($pago->id_reserva), (float) $pago->monto);

            $pago->aprobar();
        });

        BitacoraAuditoria::registrar('Actualizar', $pago, ['estado_pago' => 'Pendiente'], ['estado_pago' => $data['estado_pago']]);

        return response()->json($pago->load('reserva'));
    }

    /**
     * Verifica que la reserva aún acepte un pago por el monto indicado.
     *
     * @throws ValidationException
     */
    protected function validarReservaPagable(Reserva $reserva, float $monto): void
    {
        if (! $reserva->estaPendiente()) {
            throw ValidationException::withMessages(['id_reserva' => 'La reserva no está pendiente de pago.']);
        }

        if ($reserva->haExpirado()) {
            throw ValidationException::withMessages(['id_reserva' => 'La reserva ha expirado.']);
        }

        $saldo = $reserva->saldoPendiente();

        if ($monto > $saldo) {
            throw ValidationException::withMessages([
                'monto' => 'El monto supera el saldo pendiente de '.number_format($saldo, 2, '.', '').'.',
            ]);
        }
    }
}
