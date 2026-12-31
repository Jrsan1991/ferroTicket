<?php

namespace App\Http\Controllers;

use App\Actions\Pagos\ProcesarReembolso;
use App\Models\BitacoraAuditoria;
use App\Models\Reembolso;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Devoluciones: el personal financiero las pide y, con el permiso correspondiente, las autoriza.
 */
class ReembolsoController extends Controller
{
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Reembolso::class);

        $datos = $request->validate([
            'codigo_reserva' => ['required', 'string', 'exists:reservas,codigo_reserva'],
            'monto' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'motivo' => ['required', 'string', 'max:200'],
        ]);

        $creadas = DB::transaction(function () use ($datos, $request): array {
            $reserva = Reserva::where('codigo_reserva', $datos['codigo_reserva'])->lockForUpdate()->firstOrFail();
            $disponible = $reserva->montoReembolsable();

            if ((float) $datos['monto'] > $disponible) {
                throw ValidationException::withMessages([
                    'monto' => 'De esta reserva solo pueden devolverse USD '.number_format($disponible, 2, '.', '').'.',
                ]);
            }

            return Reembolso::solicitar($reserva, $datos['motivo'], (float) $datos['monto'], $request->user()->id_usuario);
        });

        foreach ($creadas as $reembolso) {
            BitacoraAuditoria::registrar('Crear', $reembolso, valoresNuevos: $reembolso->toArray());
        }

        if ($request->expectsJson()) {
            return response()->json($creadas, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La devolución quedó pendiente de autorización.']);

        return back();
    }

    public function update(Request $request, Reembolso $reembolso, ProcesarReembolso $procesar): JsonResponse|RedirectResponse
    {
        Gate::authorize('resolver', Reembolso::class);

        $datos = $request->validate([
            'aprobar' => ['required', 'boolean'],
            'referencia' => ['nullable', 'string', 'max:80'],
            'observacion' => ['nullable', 'string', 'max:200'],
        ]);

        $anterior = $reembolso->estado;
        $reembolso = $procesar(
            $reembolso,
            $request->user(),
            $request->boolean('aprobar'),
            $datos['referencia'] ?? null,
            $datos['observacion'] ?? null,
        );

        BitacoraAuditoria::registrar('Actualizar', $reembolso, ['estado' => $anterior], $reembolso->only(['estado', 'referencia']));

        if ($request->expectsJson()) {
            return response()->json($reembolso);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $reembolso->estado === Reembolso::PROCESADO ? 'La devolución fue realizada.' : 'La devolución fue rechazada.',
        ]);

        return back();
    }
}
