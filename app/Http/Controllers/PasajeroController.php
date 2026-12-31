<?php

namespace App\Http\Controllers;

use App\Actions\Reservas\DatosDeCompra;
use App\Models\BitacoraAuditoria;
use App\Models\Pasajero;
use App\Rules\DocumentoIdentidad;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PasajeroController extends Controller
{
    /**
     * Muestra un listado de los pasajeros.
     *
     * Los usuarios sin el permiso reservas.ver solo obtienen los pasajeros de sus propias reservas.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Pasajero::class);

        $usuario = $request->user();

        $pasajeros = Pasajero::with('reserva')
            ->unless($usuario->tienePermiso('reservas.ver'), fn ($query) => $query
                ->whereRelation('reserva', 'id_usuario', $usuario->id_usuario))
            ->orderBy('apellido')
            ->get();

        if ($request->expectsJson()) {
            return response()->json($pasajeros);
        }

        return Inertia::render('pasajeros/Index', [
            'pasajeros' => $pasajeros,
            'puedeVerTodos' => $usuario->tienePermiso('reservas.ver'),
        ]);
    }

    /**
     * Muestra el pasajero indicado junto con su boleto.
     */
    public function show(Request $request, Pasajero $pasajero): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $pasajero);

        $pasajero->load(['reserva.viaje.ruta', 'boleto']);

        if ($request->expectsJson()) {
            return response()->json($pasajero);
        }

        return Inertia::render('pasajeros/Show', [
            'pasajero' => $pasajero,
            'puedeEditar' => $request->user()->can('update', $pasajero)
                && $pasajero->reserva->estado_reserva !== 'Cancelada',
        ]);
    }

    /**
     * Corrige los datos personales del pasajero indicado.
     *
     * Los pasajeros se crean junto con su reserva y su tipo no puede cambiarse
     * porque determinó la tarifa ya cobrada.
     */
    public function update(Request $request, Pasajero $pasajero, DatosDeCompra $datosDeCompra): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $pasajero);

        $data = $request->validate([
            'tipo_documento' => ['sometimes', 'required', Rule::in(Pasajero::TIPOS_DOCUMENTO)],
            'nombre' => ['sometimes', 'required', 'string', 'max:60'],
            'apellido' => ['sometimes', 'required', 'string', 'max:60'],
            'identificacion' => [
                'bail', 'sometimes', 'required', 'string', 'max:20',
                new DocumentoIdentidad($request->string('tipo_documento', $pasajero->tipo_documento)->value()),
                Rule::unique('pasajeros', 'identificacion')
                    ->where('id_reserva', $pasajero->id_reserva)
                    ->ignore($pasajero->id_pasajero, 'id_pasajero'),
            ],
            'fecha_nacimiento' => ['sometimes', 'nullable', 'date', 'before:today'],
        ]);

        if ($pasajero->reserva->estado_reserva === 'Cancelada') {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'No se puede modificar un pasajero de una reserva cancelada'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se puede modificar un pasajero de una reserva cancelada.']);

            return back();
        }

        // La categoría no cambia, así que la fecha de nacimiento debe seguir justificándola.
        if (array_key_exists('fecha_nacimiento', $data)) {
            $datosDeCompra->comprobarElegibilidad(
                $pasajero->reserva->viaje,
                [['tipo_pasajero' => $pasajero->tipo_pasajero, 'fecha_nacimiento' => $data['fecha_nacimiento']]],
                exigirRespaldo: false,
            );
        }

        $anteriores = $pasajero->only(array_keys($data));
        $pasajero->update($data);

        BitacoraAuditoria::registrar('Actualizar', $pasajero, $anteriores, $data);

        if ($request->expectsJson()) {
            return response()->json($pasajero);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Los datos del pasajero fueron actualizados correctamente.']);

        return back();
    }

    /**
     * Descarga el documento que respalda el descuento de un pasajero.
     *
     * Vive en el disco privado: solo lo ve el titular de la reserva o el personal.
     */
    public function respaldo(Pasajero $pasajero): StreamedResponse
    {
        Gate::authorize('view', $pasajero);

        abort_unless(
            $pasajero->documento_respaldo !== null && Storage::disk(Pasajero::DISCO_RESPALDOS)->exists($pasajero->documento_respaldo),
            404,
        );

        return Storage::disk(Pasajero::DISCO_RESPALDOS)->download($pasajero->documento_respaldo);
    }
}
