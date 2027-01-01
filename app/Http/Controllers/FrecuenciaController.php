<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Frecuencia;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class FrecuenciaController extends Controller
{
    /**
     * Cuántas fechas en conflicto se detallan en el mensaje de rechazo.
     */
    protected const CONFLICTOS_LISTADOS = 3;

    /**
     * Programa de una sola vez los viajes de una frecuencia.
     *
     * Se rechaza completa si alguna salida se cruza con otro viaje del mismo convoy.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Frecuencia::class);

        $hoy = now(config('ferrocarril.zona_horaria'))->toDateString();

        $data = $request->validate([
            'id_ruta' => ['required', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')->where('estado_ruta', 'Activa')],
            'convoy' => ['nullable', 'string', 'max:60'],
            'hora_salida' => ['required', 'date_format:H:i'],
            'duracion_minutos' => ['required', 'integer', 'min:1', 'max:1440'],
            'dias_semana' => ['required', 'array', 'min:1'],
            'dias_semana.*' => ['integer', 'between:1,7', 'distinct'],
            'fecha_inicio' => ['required', 'date_format:Y-m-d', "after_or_equal:{$hoy}"],
            'fecha_fin' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_inicio'],
            'capacidad_total' => ['required', 'integer', 'min:1', 'max:'.Viaje::capacidadMaxima()],
            'precio_base' => ['required', 'numeric', 'min:0'],
        ]);

        $dias = CarbonImmutable::parse($data['fecha_inicio'])->diffInDays(CarbonImmutable::parse($data['fecha_fin'])) + 1;

        if ($dias > Frecuencia::MAX_DIAS) {
            throw ValidationException::withMessages([
                'fecha_fin' => 'Una frecuencia puede abarcar como máximo '.Frecuencia::MAX_DIAS.' días.',
            ]);
        }

        $data['dias_semana'] = $request->collect('dias_semana')->map(fn ($dia) => (int) $dia)->sort()->values()->all();
        $data['convoy'] = Viaje::nombreConvoy($data['convoy'] ?? null);

        [$frecuencia, $creados] = DB::transaction(function () use ($data): array {
            $frecuencia = Frecuencia::create($data);
            $salidas = $frecuencia->salidas();

            if ($salidas === []) {
                throw ValidationException::withMessages([
                    'fecha_fin' => 'No hay ninguna salida futura en los días y fechas elegidos.',
                ]);
            }

            $this->validarSinSolapamientos($frecuencia, $salidas);

            foreach ($salidas as $salida) {
                Viaje::create([
                    'id_ruta' => $frecuencia->id_ruta,
                    'id_frecuencia' => $frecuencia->id_frecuencia,
                    'convoy' => $frecuencia->convoy,
                    'fecha_hora_salida' => $salida['salida'],
                    'fecha_hora_llegada' => $salida['llegada'],
                    'capacidad_total' => $frecuencia->capacidad_total,
                    'asientos_disponibles' => $frecuencia->capacidad_total,
                    'precio_base' => $frecuencia->precio_base,
                ]);
            }

            BitacoraAuditoria::registrar('Creacion', $frecuencia, null, $frecuencia->attributesToArray());

            return [$frecuencia, count($salidas)];
        });

        if ($request->expectsJson()) {
            return response()->json([...$frecuencia->toArray(), 'viajes_creados' => $creados], 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $creados === 1 ? 'Se programó 1 viaje.' : "Se programaron {$creados} viajes.",
        ]);

        return back();
    }

    /**
     * Anula una frecuencia: elimina sus viajes futuros sin reservas y conserva los demás.
     */
    public function destroy(Request $request, Frecuencia $frecuencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $frecuencia);

        [$eliminados, $conservados] = DB::transaction(function () use ($frecuencia): array {
            $futuros = $frecuencia->viajes()->where('fecha_hora_salida', '>', now());
            $eliminados = (clone $futuros)->whereDoesntHave('reservas')->whereDoesntHave('boletos')->delete();
            $conservados = $futuros->count();

            BitacoraAuditoria::registrar('Eliminacion', $frecuencia, $frecuencia->attributesToArray());

            $frecuencia->delete();

            return [$eliminados, $conservados];
        });

        $mensaje = 'Frecuencia anulada: '.($eliminados === 1
            ? 'se eliminó 1 viaje futuro.'
            : "se eliminaron {$eliminados} viajes futuros.");

        if ($conservados > 0) {
            $mensaje .= $conservados === 1
                ? ' Se conservó 1 viaje con reservas.'
                : " Se conservaron {$conservados} viajes con reservas.";
        }

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => $mensaje, 'eliminados' => $eliminados, 'conservados' => $conservados]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $mensaje]);

        return back();
    }

    /**
     * Verifica que ninguna salida se cruce con otro viaje del convoy ni con las demás de la frecuencia.
     *
     * @param  list<array{salida: CarbonImmutable, llegada: CarbonImmutable}>  $salidas
     *
     * @throws ValidationException
     */
    protected function validarSinSolapamientos(Frecuencia $frecuencia, array $salidas): void
    {
        $zona = config('ferrocarril.zona_horaria');
        $conflictos = [];
        $llegadaAnterior = null;

        foreach ($salidas as $salida) {
            $chocaConLaAnterior = $llegadaAnterior !== null && $salida['salida']->lt($llegadaAnterior);

            $ocupado = $chocaConLaAnterior || Viaje::query()
                ->solapadosCon($frecuencia->convoy, $salida['salida'], $salida['llegada'])
                ->lockForUpdate()
                ->exists();

            if ($ocupado) {
                $conflictos[] = $salida['salida']->setTimezone($zona)->format('d/m/Y H:i');
            }

            $llegadaAnterior = $salida['llegada'];
        }

        if ($conflictos === []) {
            return;
        }

        $detalle = implode(', ', array_slice($conflictos, 0, self::CONFLICTOS_LISTADOS));
        $resto = count($conflictos) - self::CONFLICTOS_LISTADOS;

        if ($resto > 0) {
            $detalle .= " y {$resto} más";
        }

        throw ValidationException::withMessages([
            'hora_salida' => "{$frecuencia->convoy} ya está ocupado en: {$detalle}.",
        ]);
    }
}
