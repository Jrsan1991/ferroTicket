<?php

namespace App\Http\Controllers;

use App\Actions\Abordaje\PadronDeViaje;
use App\Actions\Abordaje\SincronizarAbordajes;
use App\Models\ValidacionAbordaje;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * El control de abordaje del andén: el escáner, el padrón para trabajar sin conexión y la
 * sincronización de lo leído mientras no había red.
 */
class AbordajeController extends Controller
{
    public function escaner(Request $request): InertiaResponse
    {
        Gate::authorize('create', ValidacionAbordaje::class);

        $hoy = now(config('ferrocarril.zona_horaria'));

        return Inertia::render('abordaje/Escaner', [
            'viajes' => Viaje::with('ruta.paradas')
                ->whereBetween('fecha_hora_salida', [$hoy->startOfDay()->utc(), $hoy->endOfDay()->utc()])
                ->orderBy('fecha_hora_salida')
                ->get()
                ->map(fn (Viaje $viaje): array => [
                    'id_viaje' => $viaje->id_viaje,
                    'fecha_hora_salida' => $viaje->fecha_hora_salida->toIso8601String(),
                    'ruta' => $viaje->ruta->nombre,
                    'estado_viaje' => $viaje->estado_viaje,
                    'estaciones' => collect([$viaje->ruta->estacion_origen])
                        ->merge($viaje->ruta->paradas->pluck('nombre'))
                        ->push($viaje->ruta->estacion_destino)
                        ->unique()
                        ->values(),
                ]),
        ]);
    }

    public function padron(Viaje $viaje, PadronDeViaje $padron): JsonResponse
    {
        Gate::authorize('create', ValidacionAbordaje::class);

        return response()->json($padron($viaje))->header('Cache-Control', 'no-store');
    }

    public function sincronizar(Request $request, SincronizarAbordajes $sincronizar): JsonResponse
    {
        Gate::authorize('create', ValidacionAbordaje::class);

        $datos = $request->validate([
            'id_dispositivo' => ['required', 'string', 'max:64'],
            'abordajes' => ['required', 'array', 'min:1', 'max:200'],
            'abordajes.*.id_local' => ['required', 'string', 'max:64', 'distinct'],
            'abordajes.*.lectura' => ['required', 'string', 'max:200'],
            'abordajes.*.estacion' => ['required', 'string', 'max:80'],
            'abordajes.*.momento' => ['required', 'date'],
            'abordajes.*.id_viaje' => ['nullable', 'integer'],
        ]);

        return response()->json([
            'resultados' => $sincronizar($datos['abordajes'], $request->user(), $datos['id_dispositivo']),
        ]);
    }
}
