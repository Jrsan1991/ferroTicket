<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\InventarioAsiento;
use App\Models\Vagon;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Vagones de un viaje y la ocupación de sus asientos.
 */
class CapacidadViajeController extends Controller
{
    /**
     * Muestra la capacidad total, libre y vendida de cada vagón del viaje.
     */
    public function show(Request $request, Viaje $viaje): JsonResponse|InertiaResponse
    {
        Gate::authorize('update', $viaje);

        $vagones = $this->resumen($viaje);

        if ($request->expectsJson()) {
            return response()->json($vagones);
        }

        return Inertia::render('viajes/Vagones', [
            'viaje' => $viaje->load('ruta'),
            'vagones' => $vagones,
            'limites' => [
                'vagones' => (int) config('ferrocarril.max_vagones'),
                'asientos' => (int) config('ferrocarril.max_asientos_por_vagon'),
            ],
        ]);
    }

    /**
     * Reconfigura los vagones del viaje. No permite quedar por debajo de los cupos comprometidos.
     */
    public function update(Request $request, Viaje $viaje): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $viaje);

        $request->validate([
            'vagones' => ['required', 'array', 'min:1', 'max:'.(int) config('ferrocarril.max_vagones')],
            'vagones.*.numero' => ['required', 'integer', 'min:1', 'max:999', 'distinct'],
            'vagones.*.capacidad' => ['required', 'integer', 'min:1', 'max:'.(int) config('ferrocarril.max_asientos_por_vagon')],
        ]);

        $capacidades = $request->collect('vagones')
            ->mapWithKeys(fn (array $vagon): array => [(int) $vagon['numero'] => (int) $vagon['capacidad']])
            ->sortKeys()
            ->all();

        DB::transaction(function () use ($viaje, $capacidades): void {
            $bloqueado = Viaje::whereKey($viaje->id_viaje)->lockForUpdate()->firstOrFail();
            $anteriores = $bloqueado->vagones()->pluck('capacidad', 'numero')->all();

            $bloqueado->configurarVagones($capacidades);

            BitacoraAuditoria::registrar('Actualizar', $bloqueado, ['vagones' => $anteriores], ['vagones' => $capacidades]);
        });

        if ($request->expectsJson()) {
            return response()->json($this->resumen($viaje));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La capacidad del viaje fue actualizada.']);

        return back();
    }

    /**
     * Resume la ocupación de cada vagón.
     *
     * @return array<int, array{numero: int, capacidad: int, libres: int, reservados: int, vendidos: int, asientos: array<int, array{numero: int, estado: string}>}>
     */
    protected function resumen(Viaje $viaje): array
    {
        return $viaje->vagones()
            ->with(['asientos' => fn ($query) => $query->orderBy('numero')])
            ->get()
            ->map(function (Vagon $vagon): array {
                $porEstado = $vagon->asientos->countBy('estado');

                return [
                    'numero' => $vagon->numero,
                    'capacidad' => $vagon->capacidad,
                    'libres' => $porEstado->get(InventarioAsiento::LIBRE, 0),
                    'reservados' => $porEstado->get(InventarioAsiento::RESERVADO, 0),
                    'vendidos' => $porEstado->get(InventarioAsiento::VENDIDO, 0),
                    'asientos' => $vagon->asientos
                        ->map(fn (InventarioAsiento $asiento): array => ['numero' => $asiento->numero, 'estado' => $asiento->estado])
                        ->all(),
                ];
            })
            ->all();
    }
}
