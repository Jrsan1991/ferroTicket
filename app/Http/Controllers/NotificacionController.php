<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class NotificacionController extends Controller
{
    /**
     * Tipos de notificación permitidos.
     *
     * @var array<int, string>
     */
    public const TIPOS = ['General', 'Reserva', 'Pago', 'Viaje', 'Incidencia'];

    /**
     * Canales de envío permitidos.
     *
     * @var array<int, string>
     */
    public const CANALES = ['Sistema', 'Email', 'SMS'];

    /**
     * Muestra las notificaciones del usuario autenticado, de la más reciente a la más antigua.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Notificacion::class);

        $usuario = $request->user();
        $notificaciones = $usuario->notificaciones()->latest()->get();

        if ($request->expectsJson()) {
            return response()->json($notificaciones);
        }

        $puedeEnviar = $usuario->can('create', Notificacion::class);

        return Inertia::render('notificaciones/Index', [
            'notificaciones' => $notificaciones,
            'usuarios' => $puedeEnviar
                ? Usuario::orderBy('apellido')->orderBy('nombre')->get(['id_usuario', 'nombre', 'apellido'])
                : [],
            'tipos' => self::TIPOS,
            'canales' => self::CANALES,
            'puedeEnviar' => $puedeEnviar,
        ]);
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
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Notificacion::class);

        $data = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,id_usuario'],
            'titulo' => ['required', 'string', 'max:120'],
            'mensaje' => ['required', 'string'],
            'tipo' => ['sometimes', 'required', Rule::in(self::TIPOS)],
            'canal' => ['sometimes', 'required', Rule::in(self::CANALES)],
        ]);

        $notificacion = Notificacion::enviar(
            Usuario::whereKey($data['id_usuario'])->firstOrFail(),
            $data['titulo'],
            $data['mensaje'],
            $data['tipo'] ?? 'General',
            $data['canal'] ?? 'Sistema',
        );

        if ($request->expectsJson()) {
            return response()->json($notificacion, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La notificación fue enviada correctamente.']);

        return back();
    }

    /**
     * Marca la notificación indicada como leída.
     */
    public function update(Request $request, Notificacion $notificacion): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $notificacion);

        $notificacion->marcarLeida();

        if ($request->expectsJson()) {
            return response()->json($notificacion);
        }

        return back();
    }

    /**
     * Elimina la notificación indicada.
     */
    public function destroy(Request $request, Notificacion $notificacion): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $notificacion);

        $notificacion->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Notificación eliminada']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La notificación fue eliminada.']);

        return back();
    }
}
