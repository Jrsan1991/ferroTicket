<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BitacoraAuditoriaController extends Controller
{
    /**
     * Display a paginated listing of the audit log, newest first.
     *
     * The log is read-only and may be filtered by entity and by user.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', BitacoraAuditoria::class);

        $filtros = $request->validate([
            'entidad' => ['nullable', 'string', 'max:60'],
            'id_usuario' => ['nullable', 'integer'],
        ]);

        return response()->json(
            BitacoraAuditoria::with('usuario')
                ->when($filtros['entidad'] ?? null, fn ($query, string $entidad) => $query->where('entidad', $entidad))
                ->when($filtros['id_usuario'] ?? null, fn ($query, $idUsuario) => $query->where('id_usuario', $idUsuario))
                ->latest('id_bitacora')
                ->paginate(50)
        );
    }

    /**
     * Display the given audit log entry.
     */
    public function show(BitacoraAuditoria $registro): JsonResponse
    {
        Gate::authorize('view', $registro);

        return response()->json($registro->load('usuario'));
    }
}
