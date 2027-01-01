<?php

namespace App\Http\Controllers;

use App\Models\Boleto;
use App\Models\IncidenciaOperativa;
use App\Models\RegistroAbordaje;
use App\Models\Vagon;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * El manifiesto de una salida: quién viaja en cada vagón, quién ya abordó y qué novedades
 * tiene el viaje. La pantalla lo vuelve a pedir cada pocos segundos.
 */
class ManifiestoController extends Controller
{
    public function __invoke(Request $request, Viaje $viaje): JsonResponse|InertiaResponse
    {
        Gate::authorize('verManifiesto', $viaje);

        $viaje->load('ruta');
        $abordajes = RegistroAbordaje::where('id_viaje', $viaje->id_viaje)->get()->keyBy('id_boleto');

        $pasajeros = Boleto::with(['pasajero', 'asiento.vagon', 'reserva'])
            ->where('id_viaje', $viaje->id_viaje)
            ->whereIn('estado_boleto', ['Emitido', 'Usado'])
            ->get()
            ->map(function (Boleto $boleto) use ($abordajes): array {
                $abordaje = $abordajes->get($boleto->id_boleto);

                return [
                    'id_boleto' => $boleto->id_boleto,
                    'codigo_boleto' => $boleto->codigo_boleto,
                    'codigo_reserva' => $boleto->reserva->codigo_reserva,
                    'nombre' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
                    'documento' => $boleto->pasajero->documentoOculto(),
                    'categoria' => $boleto->pasajero->tipo_pasajero,
                    'vagon' => $boleto->asiento?->vagon->numero,
                    'asiento' => $boleto->asiento?->numero,
                    'abordado_en' => $abordaje?->fecha_hora_abordaje->toIso8601String(),
                    'estacion' => $abordaje?->estacion,
                    'sin_conexion' => $abordaje?->origen === RegistroAbordaje::SIN_CONEXION,
                ];
            })
            ->sortBy([['vagon', 'asc'], ['asiento', 'asc']])
            ->values();

        $datos = [
            'viaje' => [
                'id_viaje' => $viaje->id_viaje,
                'ruta' => $viaje->ruta->nombre,
                'origen' => $viaje->ruta->estacion_origen,
                'destino' => $viaje->ruta->estacion_destino,
                'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                'estado_viaje' => $viaje->estado_viaje,
                'capacidad_total' => $viaje->capacidad_total,
            ],
            'vagones' => $viaje->vagones()->get()->map(fn (Vagon $vagon): int => $vagon->numero),
            'pasajeros' => $pasajeros,
            'incidencias' => IncidenciaOperativa::where('id_viaje', $viaje->id_viaje)
                ->withCount('boletosAfectados')
                ->latest('fecha_reporte')
                ->latest('id_incidencia')
                ->get(),
        ];

        if ($request->expectsJson()) {
            return response()->json($datos);
        }

        $usuario = $request->user();

        return Inertia::render('viajes/Manifiesto', [
            ...$datos,
            'tipos' => IncidenciaOperativaController::TIPOS,
            'gravedades' => IncidenciaOperativaController::GRAVEDADES,
            'permisos' => [
                'reportar' => $usuario->can('create', IncidenciaOperativa::class),
                'verIncidencias' => $usuario->can('viewAny', IncidenciaOperativa::class),
                'notificar' => $usuario->tienePermiso('notificaciones.enviar'),
                'cancelar' => $usuario->can('update', $viaje),
            ],
        ]);
    }
}
