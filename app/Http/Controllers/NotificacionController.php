<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class NotificacionController extends Controller
{
    /**
     * Muestra las notificaciones del usuario autenticado, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Notificacion::class);

        return response()->json($request->user()->notificaciones()->latest()->get());
    }

    /**
     * Muestra la notificación indicada.
     */
    public function show(Notificacion $notificacion): JsonResponse
    {
        Gate::authorize('view', $notificacion);

        return response()->json($notificacion);
    }

    /**
     * Envía una notificación a un usuario.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Notificacion::class);

        $data = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,id_usuario'],
            'titulo' => ['required', 'string', 'max:120'],
            'mensaje' => ['required', 'string'],
            'tipo' => ['sometimes', 'required', Rule::in(['General', 'Reserva', 'Pago', 'Viaje', 'Incidencia'])],
            'canal' => ['sometimes', 'required', Rule::in(['Sistema', 'Email', 'SMS'])],
        ]);

        $notificacion = Notificacion::enviar(
            Usuario::whereKey($data['id_usuario'])->firstOrFail(),
            $data['titulo'],
            $data['mensaje'],
            $data['tipo'] ?? 'General',
            $data['canal'] ?? 'Sistema',
        );

        return response()->json($notificacion, 201);
    }

    /**
     * Marca la notificación indicada como leída.
     */
    public function update(Notificacion $notificacion): JsonResponse
    {
        Gate::authorize('update', $notificacion);

        $notificacion->marcarLeida();

        return response()->json($notificacion);
    }

    /**
     * Elimina la notificación indicada.
     */
    public function destroy(Notificacion $notificacion): JsonResponse
    {
        Gate::authorize('delete', $notificacion);

        $notificacion->delete();

        return response()->json(['mensaje' => 'Notificación eliminada']);
    }
}
