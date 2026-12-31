<?php

namespace App\Http\Controllers;

use App\Actions\Reservas\LiberarVencidas;
use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Portada pública: búsqueda de viajes con su disponibilidad y tarifas, sin necesidad de cuenta.
 */
class PortalController extends Controller
{
    /**
     * Franjas en hora local del ferrocarril, desde la primera hora hasta antes de la segunda.
     *
     * @var array<string, array{int, int}>
     */
    public const FRANJAS = [
        'manana' => [0, 12],
        'tarde' => [12, 18],
        'noche' => [18, 24],
    ];

    /**
     * Máximo de viajes que muestra una búsqueda.
     */
    public const LIMITE = 20;

    public function __invoke(Request $request, LiberarVencidas $liberarVencidas): JsonResponse|InertiaResponse
    {
        $filtros = $request->validate([
            'ruta' => ['nullable', 'integer'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'horario' => ['nullable', Rule::in(array_keys(self::FRANJAS))],
        ]);

        $liberarVencidas();

        $viajes = $this->buscar($filtros);

        if ($request->expectsJson()) {
            return response()->json($viajes);
        }

        return Inertia::render('Welcome', [
            'viajes' => $viajes,
            'filtros' => [
                'ruta' => isset($filtros['ruta']) ? (int) $filtros['ruta'] : null,
                'fecha' => $filtros['fecha'] ?? null,
                'horario' => $filtros['horario'] ?? null,
            ],
            'rutas' => fn () => RutaFerroviaria::query()
                ->where('estado_ruta', 'Activa')
                ->orderBy('nombre')
                ->get(['id_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'atractivos' => fn () => AtractivoTuristico::autorizados()
                ->orderBy('nombre_emprendimiento')
                ->limit(3)
                ->get()
                ->map(fn (AtractivoTuristico $atractivo): array => [
                    'id_atractivo' => $atractivo->id_atractivo,
                    'nombre_emprendimiento' => $atractivo->nombre_emprendimiento,
                    'categoria' => $atractivo->categoria,
                    'descripcion' => $atractivo->descripcion,
                    'imagen' => $atractivo->imagenes_urls[0] ?? null,
                ]),
            'hoy' => CarbonImmutable::now(config('ferrocarril.zona_horaria'))->toDateString(),
        ]);
    }

    /**
     * Viajes a la venta que cumplen los filtros, con sus asientos libres y sus tarifas.
     *
     * @param  array{ruta?: int|string|null, fecha?: string|null, horario?: string|null}  $filtros
     * @return array<int, array<string, mixed>>
     */
    protected function buscar(array $filtros): array
    {
        $zona = config('ferrocarril.zona_horaria');
        $franja = isset($filtros['horario']) ? self::FRANJAS[$filtros['horario']] : null;
        $tarifas = [];

        return Viaje::query()
            ->with('ruta')
            ->conCuposLibres()
            ->whereRelation('ruta', 'estado_ruta', 'Activa')
            ->where('estado_viaje', 'Programado')
            ->where('fecha_hora_salida', '>', now())
            ->when($filtros['ruta'] ?? null, fn ($query, $ruta) => $query->where('id_ruta', $ruta))
            ->when($filtros['fecha'] ?? null, function ($query, string $fecha) use ($zona) {
                $dia = CarbonImmutable::createFromFormat('Y-m-d', $fecha, $zona)->startOfDay();

                $query->whereBetween('fecha_hora_salida', [$dia->utc(), $dia->endOfDay()->utc()]);
            })
            ->orderBy('fecha_hora_salida')
            ->orderBy('id_viaje')
            ->lazy(100)
            ->filter(function (Viaje $viaje) use ($franja, $zona): bool {
                if ($franja === null) {
                    return true;
                }

                $hora = $viaje->fecha_hora_salida->copy()->setTimezone($zona)->hour;

                return $hora >= $franja[0] && $hora < $franja[1];
            })
            ->take(self::LIMITE)
            ->map(function (Viaje $viaje) use (&$tarifas, $zona): array {
                // La tarifa depende de la ruta y del día del viaje: se calcula una sola vez por par.
                $clave = $viaje->id_ruta.'|'.$viaje->fecha_hora_salida->copy()->setTimezone($zona)->toDateString();
                $tarifas[$clave] ??= Tarifa::cotizarCategorias($viaje->id_ruta, $viaje->fecha_hora_salida);

                return [
                    'id_viaje' => $viaje->id_viaje,
                    'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                    'fecha_hora_llegada' => $viaje->fecha_hora_llegada?->toIso8601String(),
                    'ruta' => $viaje->ruta->only(['nombre', 'estacion_origen', 'estacion_destino']),
                    'cupos_libres' => (int) $viaje->getAttribute('cupos_libres'),
                    'capacidad_total' => $viaje->capacidad_total,
                    'tarifas' => collect($tarifas[$clave])
                        ->map(fn (array $cotizacion, string $tipo): array => [
                            'tipo_pasajero' => $tipo,
                            'precio' => $cotizacion['precio'],
                            'porcentaje' => $cotizacion['porcentaje'],
                        ])
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }
}
