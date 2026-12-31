<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Pago;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PagoController extends Controller
{
    /**
     * Muestra un listado de los pagos, del más reciente al más antiguo.
     *
     * Los usuarios sin el permiso pagos.ver solo obtienen los pagos de sus propias reservas.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Pago::class);

        $usuario = $request->user();

        $pagos = Pago::with('reserva')
            ->unless($usuario->tienePermiso('pagos.ver'), fn ($query) => $query
                ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
            ->latest()
            ->get();

        if ($request->expectsJson()) {
            return response()->json($pagos);
        }

        $puedeRegistrar = $usuario->can('create', Pago::class);

        return Inertia::render('pagos/Index', [
            'pagos' => $pagos,
            'reservasPagables' => $puedeRegistrar ? $this->reservasPagables() : [],
            'permisos' => [
                'registrar' => $puedeRegistrar,
                'editar' => $usuario->tienePermiso('pagos.editar'),
                'verTodos' => $usuario->tienePermiso('pagos.ver'),
            ],
        ]);
    }

    /**
     * Muestra el pago indicado.
     */
    public function show(Request $request, Pago $pago): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $pago);

        $pago->load(['reserva.viaje.ruta', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($pago);
        }

        return Inertia::render('pagos/Show', [
            'pago' => $pago,
            'puedeResolver' => $pago->estaPendiente() && $request->user()->can('update', $pago),
        ]);
    }

    /**
     * Registra un pago para una reserva pendiente.
     *
     * Un pago aprobado que cubra el saldo pendiente confirma la reserva.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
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

        if ($request->expectsJson()) {
            return response()->json($pago->load('reserva'), 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El pago de {$pago->monto} fue registrado como {$pago->estado_pago}.",
        ]);

        return back();
    }

    /**
     * Aprueba o rechaza un pago pendiente.
     */
    public function update(Request $request, Pago $pago): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $pago);

        $data = $request->validate([
            'estado_pago' => ['required', Rule::in(['Aprobado', 'Rechazado'])],
        ]);

        if (! $pago->estaPendiente()) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'Solo se pueden modificar pagos pendientes'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se pueden modificar pagos pendientes.']);

            return back();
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

        if ($request->expectsJson()) {
            return response()->json($pago->load('reserva'));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El pago fue {$data['estado_pago']} correctamente.",
        ]);

        return back();
    }

    /**
     * Obtiene las reservas pendientes de pago y vigentes, con su saldo por cobrar.
     *
     * @return array<int, array{id_reserva: int, codigo_reserva: string, monto_total: string, saldo_pendiente: float}>
     */
    protected function reservasPagables(): array
    {
        return Reserva::where('estado_reserva', 'Pendiente')
            ->where(fn ($query) => $query->whereNull('fecha_expiracion')->orWhere('fecha_expiracion', '>', now()))
            ->latest()
            ->get()
            ->map(fn (Reserva $reserva): array => [
                'id_reserva' => $reserva->id_reserva,
                'codigo_reserva' => $reserva->codigo_reserva,
                'monto_total' => $reserva->monto_total,
                'saldo_pendiente' => $reserva->saldoPendiente(),
            ])
            ->filter(fn (array $reserva): bool => $reserva['saldo_pendiente'] > 0)
            ->values()
            ->all();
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

        if ($reserva->tieneCobroEnCurso()) {
            throw ValidationException::withMessages(['id_reserva' => 'Hay un pago en línea en curso para esta reserva.']);
        }

        $saldo = $reserva->saldoPendiente();

        if ($monto > $saldo) {
            throw ValidationException::withMessages([
                'monto' => 'El monto supera el saldo pendiente de '.number_format($saldo, 2, '.', '').'.',
            ]);
        }
    }
}
