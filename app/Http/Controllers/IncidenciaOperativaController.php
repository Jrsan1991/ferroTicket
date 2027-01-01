<?php

namespace App\Http\Controllers;

use App\Actions\Incidencias\ReembolsarAfectados;
use App\Actions\Incidencias\RegistrarContingencia;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\IncidenciaOperativa;
use App\Models\Notificacion;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\Viaje;
use Illuminate\Database\Eloquent\Collection;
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

class IncidenciaOperativaController extends Controller
{
    /**
     * Tipos de incidencia permitidos.
     *
     * @var array<int, string>
     */
    public const TIPOS = ['Mecanica', 'Seguridad', 'Clima', 'Pasajero', 'Otra'];

    /**
     * Niveles de gravedad permitidos.
     *
     * @var array<int, string>
     */
    public const GRAVEDADES = ['Baja', 'Media', 'Alta', 'Critica'];

    /**
     * Estados permitidos para una incidencia.
     *
     * @var array<int, string>
     */
    public const ESTADOS = ['Abierta', 'En atencion', 'Resuelta'];

    /**
     * Muestra un listado de las incidencias operativas, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', IncidenciaOperativa::class);

        $incidencias = IncidenciaOperativa::with(['viaje.ruta', 'usuario'])->latest('fecha_reporte')->get();

        if ($request->expectsJson()) {
            return response()->json($incidencias);
        }

        $usuario = $request->user();

        return Inertia::render('incidencias/Index', [
            'incidencias' => $incidencias,
            'viajes' => Viaje::with('ruta')->latest('fecha_hora_salida')->limit(100)->get(),
            'tipos' => self::TIPOS,
            'gravedades' => self::GRAVEDADES,
            'estados' => self::ESTADOS,
            'permisos' => [
                'crear' => $usuario->can('create', IncidenciaOperativa::class),
                'editar' => $usuario->tienePermiso('incidencias.editar'),
                'eliminar' => $usuario->tienePermiso('incidencias.eliminar'),
                'notificar' => $usuario->tienePermiso('notificaciones.enviar'),
                'cancelar' => $usuario->tienePermiso('viajes.editar'),
            ],
        ]);
    }

    /**
     * Muestra la incidencia operativa indicada.
     */
    public function show(Request $request, IncidenciaOperativa $incidencia): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $incidencia);

        $incidencia->load(['viaje.ruta', 'usuario']);

        if ($request->expectsJson()) {
            return response()->json($incidencia);
        }

        $usuario = $request->user();

        return Inertia::render('incidencias/Show', [
            'incidencia' => $incidencia,
            'ordenes' => $this->ordenesAfectadas($incidencia),
            'permisos' => [
                'reembolsar' => $usuario->can('create', Reembolso::class) && $usuario->tienePermiso('boletos.anular'),
                'verBoletos' => $usuario->tienePermiso('boletos.ver'),
            ],
        ]);
    }

    /**
     * Las órdenes alcanzadas por la contingencia y en qué quedó cada uno de sus boletos.
     *
     * @return list<array<string, mixed>>
     */
    protected function ordenesAfectadas(IncidenciaOperativa $incidencia): array
    {
        return array_values($incidencia->boletosAfectados()
            ->with(['pasajero', 'reserva.usuario'])
            ->orderBy('boletos.id_boleto')
            ->get()
            ->groupBy('id_reserva')
            ->map(fn (Collection $boletos): array => [
                'id_reserva' => $boletos->firstOrFail()->id_reserva,
                'codigo_reserva' => $boletos->firstOrFail()->reserva->codigo_reserva,
                // El mismo correo al que se avisa; sin él, queda el teléfono.
                'contacto' => $boletos->firstOrFail()->reserva->correo_contacto ?: $boletos->firstOrFail()->reserva->usuario?->email,
                'telefono' => $boletos->firstOrFail()->reserva->telefono_contacto,
                'por_devolver' => $incidencia->tipo_contingencia === 'Cancelacion'
                    && $boletos->contains(fn (Boleto $boleto): bool => $boleto->estado_boleto === 'Emitido' && $boleto->id_viaje === $incidencia->id_viaje),
                'boletos' => $boletos->map(fn (Boleto $boleto): array => [
                    'id_boleto' => $boleto->id_boleto,
                    'codigo_boleto' => $boleto->codigo_boleto,
                    'pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
                    'estado_boleto' => $boleto->estado_boleto,
                ])->values()->all(),
            ])
            ->all());
    }

    /**
     * Reporta una nueva incidencia operativa.
     *
     * Con un retraso o una cancelación, además identifica a los pasajeros afectados y les
     * avisa; cancelar la salida exige poder editar viajes.
     */
    public function store(Request $request, RegistrarContingencia $contingencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', IncidenciaOperativa::class);

        $data = $request->validate([
            ...$this->incidenciaRules(),
            'id_viaje' => ['nullable', 'required_if:tipo_contingencia,Retraso,Cancelacion', 'integer', 'exists:viajes,id_viaje'],
            'tipo_contingencia' => ['sometimes', 'required', Rule::in(IncidenciaOperativa::CONTINGENCIAS)],
            'minutos_retraso' => ['nullable', 'required_if:tipo_contingencia,Retraso', 'integer', 'min:1', 'max:1440'],
            'acciones' => ['nullable', 'string', 'max:2000'],
            'notificar_pasajeros' => ['sometimes', 'boolean'],
        ], [
            'id_viaje.required_if' => 'Indica el viaje afectado.',
            'minutos_retraso.required_if' => 'Indica cuántos minutos se retrasa.',
        ]);

        $tipo = $data['tipo_contingencia'] ?? 'Novedad';
        $notificar = $tipo !== 'Novedad' || $request->boolean('notificar_pasajeros');
        $viaje = isset($data['id_viaje']) ? Viaje::findOrFail($request->integer('id_viaje')) : null;

        if ($notificar && $viaje !== null) {
            Gate::authorize('create', Notificacion::class);
        }

        if ($tipo === 'Cancelacion') {
            Gate::authorize('update', $viaje);
        }

        if ($viaje !== null && (
            ($tipo === 'Cancelacion' && $viaje->estado_viaje === 'Finalizado')
            || ($tipo === 'Retraso' && in_array($viaje->estado_viaje, ['Finalizado', 'Cancelado'], true))
        )) {
            throw ValidationException::withMessages([
                'id_viaje' => "El viaje está en estado {$viaje->estado_viaje}: no admite esa contingencia.",
            ]);
        }

        [$incidencia, $afectados] = DB::transaction(function () use ($data, $request, $contingencia, $notificar): array {
            $incidencia = IncidenciaOperativa::create([
                ...Arr::except($data, 'notificar_pasajeros'),
                'id_usuario' => $request->user()->id_usuario,
                'estado_incidencia' => 'Abierta',
                'fecha_reporte' => now(),
            ]);

            return [$incidencia, $notificar && $incidencia->id_viaje !== null ? $contingencia($incidencia) : null];
        });

        BitacoraAuditoria::registrar('Crear', $incidencia, valoresNuevos: $incidencia->toArray());

        if ($request->expectsJson()) {
            return response()->json([...$incidencia->load('viaje.ruta')->toArray(), 'afectados' => $afectados], 201);
        }

        $sinCorreo = $afectados['sin_correo'] ?? 0;

        Inertia::flash('toast', ['type' => $sinCorreo > 0 ? 'warning' : 'success', 'message' => match (true) {
            $afectados === null => 'La incidencia fue reportada correctamente.',
            $afectados['boletos'] === 0 => 'Incidencia registrada. No había boletos vendidos para este viaje.',
            $sinCorreo === 0 => "Incidencia registrada. Aviso por correo a {$afectados['ordenes']} orden(es) con {$afectados['boletos']} boleto(s).",
            default => "Incidencia registrada: {$afectados['boletos']} boleto(s) en {$afectados['ordenes']} orden(es). {$sinCorreo} sin correo: hay que avisarles por teléfono o en boletería.",
        }]);

        return back();
    }

    /**
     * Devuelve a una orden lo pagado por sus boletos de un viaje cancelado.
     */
    public function reembolsar(Request $request, IncidenciaOperativa $incidencia, ReembolsarAfectados $reembolsar): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Reembolso::class);
        abort_unless($request->user()->tienePermiso('boletos.anular'), 403);

        abort_unless($incidencia->tipo_contingencia === 'Cancelacion', 409, 'Solo una cancelación se devuelve desde aquí.');

        $request->validate(['id_reserva' => ['required', 'integer', 'exists:reservas,id_reserva']]);
        $reembolsos = $reembolsar($incidencia, Reserva::findOrFail($request->integer('id_reserva')), $request->user());

        foreach ($reembolsos as $reembolso) {
            BitacoraAuditoria::registrar('Crear', $reembolso, valoresNuevos: $reembolso->toArray());
        }

        if ($request->expectsJson()) {
            return response()->json($reembolsos, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $reembolsos === []
            ? 'Boletos anulados. La orden no tenía saldo por devolver.'
            : 'Boletos anulados. La devolución quedó pendiente de autorización.']);

        return back();
    }

    /**
     * Actualiza la incidencia operativa indicada.
     *
     * Al resolver la incidencia se registra la fecha y hora de resolución; al reabrirla se limpia ese valor.
     */
    public function update(Request $request, IncidenciaOperativa $incidencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $incidencia);

        $data = $request->validate([
            ...collect($this->incidenciaRules())->map(fn (array $rules) => ['sometimes', ...$rules])->all(),
            'estado_incidencia' => ['sometimes', 'required', Rule::in(self::ESTADOS)],
            'acciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        // Los afectados ya fueron avisados con ese viaje: no puede pasar a ser de otro.
        if (array_key_exists('id_viaje', $data)
            && (int) $data['id_viaje'] !== (int) $incidencia->id_viaje
            && $incidencia->boletosAfectados()->exists()) {
            throw ValidationException::withMessages([
                'id_viaje' => 'La incidencia ya tiene boletos afectados: no puede cambiar de viaje.',
            ]);
        }

        if (isset($data['estado_incidencia']) && $data['estado_incidencia'] !== $incidencia->estado_incidencia) {
            $data['fecha_resolucion'] = $data['estado_incidencia'] === 'Resuelta' ? now() : null;
        }

        $anteriores = $incidencia->only(array_keys($data));
        $incidencia->update($data);

        BitacoraAuditoria::registrar('Actualizar', $incidencia, $anteriores, $incidencia->only(array_keys($data)));

        if ($request->expectsJson()) {
            return response()->json($incidencia->load('viaje.ruta'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La incidencia fue actualizada correctamente.']);

        return back();
    }

    /**
     * Elimina la incidencia operativa indicada.
     */
    public function destroy(Request $request, IncidenciaOperativa $incidencia): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $incidencia);

        // Es la constancia de a quién afectó y se le avisó: se resuelve, no se borra.
        if ($incidencia->boletosAfectados()->exists()) {
            $mensaje = 'La incidencia tiene boletos afectados: márcala como resuelta en lugar de eliminarla.';

            if ($request->expectsJson()) {
                return response()->json(['mensaje' => $mensaje], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

            return back();
        }

        BitacoraAuditoria::registrar('Eliminar', $incidencia, valoresAnteriores: $incidencia->toArray());

        $incidencia->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Incidencia eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La incidencia fue eliminada correctamente.']);

        return to_route('incidencias.index');
    }

    /**
     * Obtiene las reglas de validación compartidas por store y update.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function incidenciaRules(): array
    {
        return [
            'id_viaje' => ['nullable', 'integer', 'exists:viajes,id_viaje'],
            'tipo_incidencia' => ['required', Rule::in(self::TIPOS)],
            'descripcion' => ['required', 'string'],
            'nivel_gravedad' => ['sometimes', 'required', Rule::in(self::GRAVEDADES)],
        ];
    }
}
