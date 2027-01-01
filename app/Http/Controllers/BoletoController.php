<?php

namespace App\Http\Controllers;

use App\Actions\Boletos\AnularBoleto;
use App\Actions\Boletos\FirmaBoleto;
use App\Actions\Boletos\ReprogramarBoleto;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\CambioBoleto;
use App\Models\Viaje;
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

        $boletos = Boleto::with(['pasajero', 'tarifa', 'asiento.vagon', 'reserva.viaje.ruta', 'viaje.ruta'])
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
    public function show(Request $request, Boleto $boleto, ReprogramarBoleto $reprogramar): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $boleto);

        $boleto->load(['pasajero', 'tarifa', 'asiento.vagon', 'reserva.viaje.ruta.paradas', 'viaje.ruta.paradas', 'validaciones.usuario']);
        $boleto->setAttribute('vigencia', $boleto->vigencia());

        if ($request->expectsJson()) {
            return response()->json($boleto);
        }

        $puedeCambiar = $request->user()->can('anular', $boleto);
        $puedeReprogramar = $puedeCambiar && $reprogramar->rechazoDelBoleto($boleto) === null;

        return Inertia::render('boletos/Show', [
            'boleto' => $boleto,
            'puedeAnular' => $puedeCambiar && $boleto->puedeAnularse(),
            'puedeReprogramar' => $puedeReprogramar,
            'salidas' => $puedeReprogramar ? $this->salidasParaCambio($boleto, $reprogramar) : [],
            'cambios' => $this->historial($boleto, conOperador: $request->user()->tienePermiso('boletos.ver')),
        ]);
    }

    /**
     * Las próximas salidas de la ruta, con los asientos libres y, si no sirven, por qué.
     *
     * @return list<array<string, mixed>>
     */
    protected function salidasParaCambio(Boleto $boleto, ReprogramarBoleto $reprogramar): array
    {
        return array_values(Viaje::with('ruta')
            ->where('id_ruta', $boleto->viaje->id_ruta)
            ->where('estado_viaje', 'Programado')
            ->where('fecha_hora_salida', '>', now())
            ->whereKeyNot($boleto->id_viaje)
            ->orderBy('fecha_hora_salida')
            ->limit(60)
            ->get()
            ->map(function (Viaje $viaje) use ($boleto, $reprogramar): array {
                $libres = $viaje->cuposALaVenta();

                return [
                    'id_viaje' => $viaje->id_viaje,
                    'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                    'libres' => $libres,
                    'motivo' => $reprogramar->rechazoDeDestino($boleto, $viaje)
                        ?? ($libres === 0 ? 'Sin asientos libres.' : null),
                ];
            })
            ->all());
    }

    /**
     * Los cambios sufridos por este boleto y, si reemplazó a otro, ese cambio también.
     *
     * @return list<array<string, mixed>>
     */
    protected function historial(Boleto $boleto, bool $conOperador): array
    {
        return array_values(CambioBoleto::with(['usuario', 'viajeAnterior', 'viajeNuevo'])
            ->where(fn (Builder $query) => $query
                ->where('id_boleto', $boleto->id_boleto)
                ->orWhere('id_boleto_nuevo', $boleto->id_boleto))
            ->orderBy('id_cambio')
            ->get()
            ->map(fn (CambioBoleto $cambio): array => [
                'id_cambio' => $cambio->id_cambio,
                'tipo' => $cambio->tipo,
                'motivo' => $cambio->motivo,
                'fecha_cambio' => $cambio->fecha_cambio->toIso8601String(),
                'codigo_anterior' => $cambio->codigo_anterior,
                'codigo_nuevo' => $cambio->codigo_nuevo,
                'id_boleto_anterior' => $cambio->id_boleto,
                'id_boleto_nuevo' => $cambio->id_boleto_nuevo,
                'salida_anterior' => $cambio->viajeAnterior?->fecha_hora_salida->toIso8601String(),
                'salida_nueva' => $cambio->viajeNuevo?->fecha_hora_salida->toIso8601String(),
                'asiento_anterior' => $cambio->asiento_anterior,
                'asiento_nuevo' => $cambio->asiento_nuevo,
                'operador' => $conOperador ? $cambio->usuario?->name : null,
            ])
            ->all());
    }

    /**
     * Actualiza el boleto indicado.
     *
     * Los boletos se emiten mediante reservas y pagos; el único cambio manual permitido es
     * anularlo, dejando el motivo.
     */
    public function update(Request $request, Boleto $boleto, AnularBoleto $anular): JsonResponse|RedirectResponse
    {
        Gate::authorize('anular', $boleto);

        $datos = $request->validate([
            'estado_boleto' => ['required', Rule::in(['Anulado'])],
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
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
        $anular($boleto, $datos['motivo'], $request->user());

        BitacoraAuditoria::registrar('Anular', $boleto, ['estado_boleto' => $anterior], [
            'estado_boleto' => 'Anulado',
            'motivo' => $datos['motivo'],
        ]);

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
