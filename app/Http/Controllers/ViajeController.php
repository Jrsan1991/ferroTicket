<?php

namespace App\Http\Controllers;

use App\Actions\Incidencias\RegistrarContingencia;
use App\Models\Frecuencia;
use App\Models\RutaFerroviaria;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ViajeController extends Controller
{
    /**
     * Muestra un listado de los viajes, del más próximo al más lejano.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Viaje::class);

        $viajes = Viaje::with('ruta')->orderBy('fecha_hora_salida')->get();

        if ($request->expectsJson()) {
            return response()->json($viajes);
        }

        $usuario = $request->user();

        return Inertia::render('viajes/Index', [
            'viajes' => $viajes,
            'puedeVerManifiesto' => $usuario->tienePermiso('incidencias.ver') || $usuario->tienePermiso('validaciones.ver'),
            'rutas' => RutaFerroviaria::activas()->orderBy('nombre')->get(['id_ruta', 'codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino']),
            'estados' => Viaje::ESTADOS,
            'convoyes' => Viaje::query()->distinct()->orderBy('convoy')->pluck('convoy'),
            'frecuencias' => Frecuencia::with('ruta')
                ->whereDate('fecha_fin', '>=', now(config('ferrocarril.zona_horaria'))->toDateString())
                ->withCount(['viajes' => fn ($query) => $query->where('fecha_hora_salida', '>', now())])
                ->orderBy('fecha_inicio')
                ->get(),
            'permisos' => [
                'crear' => $usuario->can('create', Viaje::class),
                'editar' => $usuario->tienePermiso('viajes.editar'),
                'eliminar' => $usuario->tienePermiso('viajes.eliminar'),
            ],
        ]);
    }

    /**
     * Muestra el viaje indicado.
     */
    public function show(Request $request, Viaje $viaje): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $viaje);

        $viaje->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($viaje);
        }

        return Inertia::render('viajes/Show', [
            'viaje' => $viaje->loadCount('reservas'),
            'puedeReservar' => $viaje->aceptaReservas() && $viaje->asientos_disponibles > 0,
            'puedeVerManifiesto' => $request->user()->can('verManifiesto', $viaje),
        ]);
    }

    /**
     * Almacena un nuevo viaje.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Viaje::class);

        $data = $request->validate([
            'id_ruta' => ['required', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')->where('estado_ruta', 'Activa')],
            'convoy' => ['nullable', 'string', 'max:60'],
            'fecha_hora_salida' => ['required', 'date', 'after:now'],
            'fecha_hora_llegada' => ['nullable', 'date', 'after:fecha_hora_salida'],
            'capacidad_total' => ['required', 'integer', 'min:1', 'max:'.Viaje::capacidadMaxima()],
            'asientos_disponibles' => ['nullable', 'integer', 'min:0', 'lte:capacidad_total'],
            'precio_base' => ['required', 'numeric', 'min:0'],
            'estado_viaje' => ['sometimes', 'required', Rule::in(Viaje::ESTADOS)],
        ]);

        $data = $this->fechasEnUtc($data);
        $data['asientos_disponibles'] ??= $data['capacidad_total'];
        $data['convoy'] = Viaje::nombreConvoy($data['convoy'] ?? null);

        $viaje = DB::transaction(function () use ($data): Viaje {
            $viaje = new Viaje($data);
            $viaje->asignarLlegadaPredeterminada();
            $this->validarSinSolapamiento($viaje);
            $viaje->save();

            return $viaje;
        })->load('ruta');

        if ($request->expectsJson()) {
            return response()->json($viaje, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El viaje fue programado correctamente.']);

        return back();
    }

    /**
     * Actualiza el viaje indicado.
     */
    public function update(Request $request, Viaje $viaje, RegistrarContingencia $contingencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $viaje);

        $data = $request->validate([
            'id_ruta' => ['sometimes', 'required', 'integer', Rule::exists('rutas_ferroviarias', 'id_ruta')->where('estado_ruta', 'Activa')],
            'convoy' => ['sometimes', 'nullable', 'string', 'max:60'],
            'fecha_hora_salida' => ['sometimes', 'required', 'date'],
            'fecha_hora_llegada' => ['sometimes', 'nullable', 'date'],
            'capacidad_total' => ['sometimes', 'required', 'integer', 'min:1', 'max:'.(int) config('ferrocarril.max_vagones') * (int) config('ferrocarril.max_asientos_por_vagon')],
            'asientos_disponibles' => ['sometimes', 'required', 'integer', 'min:0'],
            'precio_base' => ['sometimes', 'required', 'numeric', 'min:0'],
            'estado_viaje' => ['sometimes', 'required', Rule::in(Viaje::ESTADOS)],
        ]);

        $data = $this->fechasEnUtc($data);

        if (array_key_exists('convoy', $data)) {
            $data['convoy'] = Viaje::nombreConvoy($data['convoy']);
        }

        $aviso = DB::transaction(function () use ($viaje, $data, $request, $contingencia): ?array {
            $estadoAnterior = $viaje->estado_viaje;
            $ocupabaConvoy = ! in_array($viaje->estado_viaje, Viaje::ESTADOS_SIN_CONVOY, true);
            $capacidad = isset($data['capacidad_total']) ? (int) $data['capacidad_total'] : null;
            $libres = isset($data['asientos_disponibles']) ? (int) $data['asientos_disponibles'] : null;

            // La capacidad y los disponibles se aplican sobre el inventario de asientos.
            $viaje->fill(Arr::except($data, ['capacidad_total', 'asientos_disponibles']));
            $viaje->asignarLlegadaPredeterminada();
            $this->validarConsistencia($viaje, $libres, $capacidad ?? $viaje->capacidad_total);

            // Solo se revisa el solapamiento si cambia lo que ocupa el convoy.
            if (! $ocupabaConvoy || $viaje->isDirty(['convoy', 'fecha_hora_salida', 'fecha_hora_llegada'])) {
                $this->validarSinSolapamiento($viaje);
            }

            $viaje->save();

            if ($capacidad !== null && $capacidad !== $viaje->capacidad_total) {
                $viaje->redimensionar($capacidad);
            }

            if ($libres !== null) {
                $viaje->fijarDisponibles($libres);
            }

            return $this->avisarSiDejaDeSalir($viaje, $estadoAnterior, $request->user()->id_usuario, $contingencia);
        });

        if ($request->expectsJson()) {
            return response()->json($viaje->load('ruta'));
        }

        $sinCorreo = $aviso['sin_correo'] ?? 0;

        Inertia::flash('toast', $sinCorreo > 0
            ? ['type' => 'warning', 'message' => "El viaje fue actualizado. {$sinCorreo} orden(es) sin correo: hay que avisarles por teléfono o en boletería."]
            : ['type' => 'success', 'message' => 'El viaje fue actualizado correctamente.']);

        return back();
    }

    /**
     * Cancelar o suspender desde la programación deja la misma constancia y avisa igual
     * que registrarlo como incidencia.
     *
     * @return array{boletos: int, ordenes: int, sin_correo: int}|null Lo avisado, si hubo a quién.
     */
    protected function avisarSiDejaDeSalir(Viaje $viaje, string $estadoAnterior, int $idUsuario, RegistrarContingencia $contingencia): ?array
    {
        if ($viaje->estado_viaje === $estadoAnterior
            || ! in_array($viaje->estado_viaje, Viaje::ESTADOS_SIN_CONVOY, true)
            || ! $viaje->boletos()->whereIn('estado_boleto', ['Emitido', 'Usado'])->exists()) {
            return null;
        }

        $cancelado = $viaje->estado_viaje === 'Cancelado';

        return $contingencia($viaje->incidencias()->create([
            'id_usuario' => $idUsuario,
            'tipo_incidencia' => 'Otra',
            'tipo_contingencia' => $cancelado ? 'Cancelacion' : 'Novedad',
            'nivel_gravedad' => $cancelado ? 'Critica' : 'Alta',
            'descripcion' => $cancelado
                ? 'La salida se canceló desde la programación de viajes.'
                : 'La salida quedó suspendida desde la programación de viajes.',
            'fecha_reporte' => now(),
        ]));
    }

    /**
     * Elimina el viaje indicado.
     */
    public function destroy(Request $request, Viaje $viaje): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $viaje);

        // Un viaje sin reservas propias puede tener boletos que llegaron por cambio de fecha.
        if ($viaje->reservas()->exists() || $viaje->boletos()->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'El viaje tiene reservas asociadas'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se puede eliminar el viaje porque tiene reservas asociadas.']);

            return back();
        }

        $viaje->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Viaje eliminado']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El viaje fue eliminado correctamente.']);

        return to_route('viajes.index');
    }

    /**
     * Verifica que el viaje actualizado parcialmente siga teniendo horarios y asientos coherentes.
     *
     * @throws ValidationException
     */
    protected function validarConsistencia(Viaje $viaje, ?int $libres, int $capacidad): void
    {
        $errores = [];

        if ($viaje->fecha_hora_llegada && $viaje->fecha_hora_llegada->lte($viaje->fecha_hora_salida)) {
            $errores['fecha_hora_llegada'] = 'La fecha de llegada debe ser posterior a la de salida.';
        }

        if ($libres !== null && $libres > $capacidad) {
            $errores['asientos_disponibles'] = 'Los asientos disponibles no pueden superar la capacidad total.';
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    /**
     * Rechaza un horario que se cruza con otro viaje del mismo convoy.
     *
     * @throws ValidationException
     */
    protected function validarSinSolapamiento(Viaje $viaje): void
    {
        if (in_array($viaje->estado_viaje, Viaje::ESTADOS_SIN_CONVOY, true)) {
            return;
        }

        $otro = Viaje::query()
            ->solapadosCon($viaje->convoy, $viaje->fecha_hora_salida, $viaje->fecha_hora_llegada)
            ->when($viaje->exists, fn ($query) => $query->whereKeyNot($viaje->getKey()))
            ->lockForUpdate()
            ->first();

        if ($otro !== null) {
            throw ValidationException::withMessages([
                'fecha_hora_salida' => "{$viaje->convoy} ya tiene un viaje {$otro->horarioLocal()}.",
            ]);
        }
    }

    /**
     * Lleva a UTC las fechas recibidas, sea cual sea la zona horaria con la que lleguen.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function fechasEnUtc(array $data): array
    {
        foreach (['fecha_hora_salida', 'fecha_hora_llegada'] as $campo) {
            if (isset($data[$campo])) {
                $data[$campo] = CarbonImmutable::parse($data[$campo])->utc();
            }
        }

        return $data;
    }
}
