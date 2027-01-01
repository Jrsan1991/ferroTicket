<?php

namespace App\Http\Controllers;

use App\Actions\Avisos\DespacharAvisos;
use App\Models\BitacoraAuditoria;
use App\Models\NotificacionEnviada;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * El registro de los correos enviados a los pasajeros, con su acuse, para auditar y
 * reenviar los que fallaron.
 */
class AvisoController extends Controller
{
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', NotificacionEnviada::class);

        $estado = $request->validate([
            'estado' => ['nullable', Rule::in([
                NotificacionEnviada::PENDIENTE,
                NotificacionEnviada::ENVIADO,
                NotificacionEnviada::FALLIDO,
            ])],
        ])['estado'] ?? null;

        $envios = NotificacionEnviada::with('reserva:id_reserva,codigo_reserva')
            ->when($estado !== null, fn ($query) => $query->where('estado', $estado))
            ->latest('id_envio')
            ->limit(200)
            ->get();

        if ($request->expectsJson()) {
            return response()->json($envios);
        }

        return Inertia::render('avisos/Index', [
            'envios' => $envios,
            'estado' => $estado,
            'resumen' => NotificacionEnviada::query()
                ->selectRaw('estado, COUNT(*) as total')
                ->groupBy('estado')
                ->pluck('total', 'estado'),
        ]);
    }

    public function reenviar(Request $request, NotificacionEnviada $envio, DespacharAvisos $avisos): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $envio);

        abort_if($envio->estado === NotificacionEnviada::ENVIADO, 409, 'Este correo ya fue aceptado por el servidor.');

        $enviado = $avisos->enviar($envio, forzar: true);
        $envio->refresh();

        BitacoraAuditoria::registrar('Reenviar', $envio, valoresNuevos: [
            'estado' => $envio->estado,
            'intentos' => $envio->intentos,
        ]);

        if ($request->expectsJson()) {
            return response()->json($envio);
        }

        Inertia::flash('toast', $enviado
            ? ['type' => 'success', 'message' => "Correo enviado a {$envio->destinatario}."]
            : ['type' => 'error', 'message' => "No se pudo enviar: {$envio->ultimo_error}"]);

        return back();
    }
}
