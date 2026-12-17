<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RolController extends Controller
{
    /**
     * Display a listing of the roles.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Rol::class);

        return response()->json(Rol::all());
    }

    /**
     * Store a newly created role.
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Rol::class);

        $data = $request->validate([
            'nombre' => 'required|string|max:60|unique:roles,nombre',
            'tipo_rol' => 'required|string|max:40',
            'descripcion' => 'nullable|string',
            'permisos' => 'nullable|array',
            'permisos.*' => 'string',
        ]);

        return response()->json(Rol::create($data), 201);
    }

    /**
     * Update the given role.
     */
    public function update(Request $request, Rol $rol): JsonResponse
    {
        Gate::authorize('update', $rol);

        $data = $request->validate([
            'nombre' => 'sometimes|required|string|max:60|unique:roles,nombre,'.$rol->id_rol.',id_rol',
            'tipo_rol' => 'sometimes|required|string|max:40',
            'descripcion' => 'nullable|string',
            'permisos' => 'nullable|array',
            'permisos.*' => 'string',
        ]);

        $rol->update($data);

        return response()->json($rol);
    }

    /**
     * Remove the given role.
     */
    public function destroy(Rol $rol): JsonResponse
    {
        Gate::authorize('delete', $rol);

        if ($rol->usuarios()->exists()) {
            return response()->json(['mensaje' => 'El rol tiene usuarios asignados'], 409);
        }

        $rol->delete();

        return response()->json(['mensaje' => 'Rol eliminado']);
    }
}
