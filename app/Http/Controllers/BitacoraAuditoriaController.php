<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class BitacoraAuditoriaController extends Controller
{
    /**
     * Muestra un listado paginado de la bitácora de auditoría, del más reciente al más antiguo.
     *
     * La bitácora es de solo lectura y puede filtrarse por entidad y por usuario.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', BitacoraAuditoria::class);

        $filtros = $request->validate([
            'entidad' => ['nullable', 'string', 'max:60'],
            'id_usuario' => ['nullable', 'integer'],
        ]);

        $registros = BitacoraAuditoria::with('usuario')
            ->when($filtros['entidad'] ?? null, fn ($query, string $entidad) => $query->where('entidad', $entidad))
            ->when($filtros['id_usuario'] ?? null, fn ($query, $idUsuario) => $query->where('id_usuario', $idUsuario))
            ->latest('id_bitacora')
            ->paginate(50);

        if ($request->expectsJson()) {
            return response()->json($registros);
        }

        return Inertia::render('bitacora/Index', [
            'registros' => $registros->withQueryString(),
            'filtros' => [
                'entidad' => $filtros['entidad'] ?? null,
                'id_usuario' => $filtros['id_usuario'] ?? null,
            ],
            'entidades' => BitacoraAuditoria::distinct()->orderBy('entidad')->pluck('entidad'),
            'usuarios' => Usuario::whereIn('id_usuario', BitacoraAuditoria::whereNotNull('id_usuario')->distinct()->select('id_usuario'))
                ->orderBy('apellido')
                ->get(['id_usuario', 'nombre', 'apellido']),
        ]);
    }

    /**
     * Muestra el registro indicado de la bitácora de auditoría.
     */
    public function show(Request $request, BitacoraAuditoria $registro): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $registro);

        $registro->load('usuario');

        if ($request->expectsJson()) {
            return response()->json($registro);
        }

        return Inertia::render('bitacora/Show', ['registro' => $registro]);
    }
}
