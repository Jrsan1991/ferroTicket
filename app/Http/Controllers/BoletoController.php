<?php

namespace App\Http\Controllers;

use App\Actions\Boletos\FirmaBoleto;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BoletoController extends Controller
{
    /**
     * Muestra un listado de los boletos, del más reciente al más antiguo, con su vigencia.
     *
     * Los usuarios sin el permiso boletos.ver solo obtienen los boletos de sus propias
     * reservas. Puede buscarse por código, UUID, documento del pasajero u orden.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Boleto::class);

        $usuario = $request->user();
        $buscar = trim((string) ($request->validate(['buscar' => ['nullable', 'string', 'max:200']])['buscar'] ?? ''));

        $boletos = Boleto::with(['pasajero', 'tarifa', 'asiento.vagon', 'reserva.viaje.ruta'])
            ->unless($usuario->tienePermiso('boletos.ver'), fn ($query) => $query
                ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
            ->when($buscar !== '', fn (Builder $query) => $this->buscar($query, $buscar))
            ->latest()
            ->get()
            ->each(fn (Boleto $boleto) => $boleto->setAttribute('vigencia', $boleto->vigencia()));

        if ($request->expectsJson()) {
            return response()->json($boletos);
        }

        return Inertia::render('boletos/Index', [
            'boletos' => $boletos,
            'buscar' => $buscar,
            'puedeAnular' => $usuario->tienePermiso('boletos.anular'),
            'puedeVerTodos' => $usuario->tienePermiso('boletos.ver'),
        ]);
    }

    /**
     * Coincidencias exactas, para que se resuelvan con los índices.
     *
     * @param  Builder<Boleto>  $query
     * @return Builder<Boleto>
     */
    protected function buscar(Builder $query, string $texto): Builder
    {
        // Lo leído de un QR solo sirve si su firma es auténtica.
        if (FirmaBoleto::esContenidoQr($texto)) {
            return $query->whereKey(FirmaBoleto::verificar($texto)->id_boleto ?? 0);
        }

        return $query->where(fn (Builder $opciones) => $opciones
            ->where('codigo_boleto', mb_strtoupper($texto))
            ->orWhere('uuid', mb_strtolower($texto))
            ->orWhereRelation('pasajero', 'identificacion', $texto)
            ->orWhereRelation('reserva', 'codigo_reserva', mb_strtoupper($texto)));
    }

    /**
     * Muestra el boleto indicado.
     */
    public function show(Request $request, Boleto $boleto): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $boleto);

        $boleto->load(['pasajero', 'tarifa', 'asiento.vagon', 'reserva.viaje.ruta.paradas', 'validaciones.usuario']);
        $boleto->setAttribute('vigencia', $boleto->vigencia());

        if ($request->expectsJson()) {
            return response()->json($boleto);
        }

        return Inertia::render('boletos/Show', [
            'boleto' => $boleto,
            'puedeAnular' => $request->user()->can('anular', $boleto) && $boleto->puedeAnularse(),
        ]);
    }

    /**
     * Actualiza el boleto indicado.
     *
     * Los boletos se emiten mediante reservas y pagos; el único cambio manual permitido es anularlo.
     */
    public function update(Request $request, Boleto $boleto): JsonResponse|RedirectResponse
    {
        Gate::authorize('anular', $boleto);

        $request->validate([
            'estado_boleto' => ['required', Rule::in(['Anulado'])],
        ]);

        $pagandose = $boleto->estado_boleto === 'Pendiente' && $boleto->reserva->tieneCobroEnCurso();

        if (! $boleto->puedeAnularse() || $pagandose) {
            $mensaje = $pagandose
                ? 'No se puede anular un boleto mientras su orden se está pagando'
                : "No se puede anular un boleto en estado {$boleto->estado_boleto}";

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => "{$mensaje}."]);

            return back();
        }

        $anterior = $boleto->estado_boleto;
        $boleto->anular();

        BitacoraAuditoria::registrar('Anular', $boleto, ['estado_boleto' => $anterior], ['estado_boleto' => 'Anulado']);

        if ($request->expectsJson()) {
            return response()->json($boleto);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El boleto {$boleto->codigo_boleto} fue anulado correctamente.",
        ]);

        return back();
    }
}
