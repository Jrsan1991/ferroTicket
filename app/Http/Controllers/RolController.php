<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RolController extends Controller
{
    /**
     * Muestra un listado de los roles.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Rol::class);

        if ($request->expectsJson()) {
            return response()->json(Rol::all());
        }

        return Inertia::render('roles/Index', [
            'roles' => Rol::withCount('usuarios')->orderBy('nombre')->get(),
            'permisosDisponibles' => Rol::PERMISOS_DISPONIBLES,
            'puedeGestionar' => $request->user()->can('create', Rol::class),
        ]);
    }

    /**
     * Almacena un nuevo rol.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Rol::class);

        $data = $request->validate([
            'nombre' => 'required|string|max:60|unique:roles,nombre',
            'tipo_rol' => 'required|string|max:40',
            'descripcion' => 'nullable|string',
            'permisos' => 'nullable|array',
            'permisos.*' => ['string', Rule::in(Rol::PERMISOS_DISPONIBLES)],
        ]);

        $rol = Rol::create($data);

        if ($request->expectsJson()) {
            return response()->json($rol, 201);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "El rol {$rol->nombre} fue creado correctamente."]);

        return back();
    }

    /**
     * Actualiza el rol indicado.
     */
    public function update(Request $request, Rol $rol): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $rol);

        $data = $request->validate([
            'nombre' => 'sometimes|required|string|max:60|unique:roles,nombre,'.$rol->id_rol.',id_rol',
            'tipo_rol' => 'sometimes|required|string|max:40',
            'descripcion' => 'nullable|string',
            'permisos' => 'nullable|array',
            'permisos.*' => ['string', Rule::in(Rol::PERMISOS_DISPONIBLES)],
        ]);

        $anteriores = $rol->permisos;

        $rol->update($data);

        if (array_diff($anteriores, $rol->permisos) !== [] || array_diff($rol->permisos, $anteriores) !== []) {
            BitacoraAuditoria::registrar('Actualizar', $rol, ['permisos' => $anteriores], ['permisos' => $rol->permisos]);
        }

        if ($request->expectsJson()) {
            return response()->json($rol);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "El rol {$rol->nombre} fue actualizado correctamente."]);

        return back();
    }

    /**
     * Elimina el rol indicado.
     */
    public function destroy(Request $request, Rol $rol): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $rol);

        if ($rol->usuarios()->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'El rol tiene usuarios asignados'], 409);
            }

            Inertia::flash('toast', ['type' => 'error', 'message' => 'No se puede eliminar el rol porque tiene usuarios asignados.']);

            return back();
        }

        $rol->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Rol eliminado']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'El rol fue eliminado correctamente.']);

        return back();
    }
}
