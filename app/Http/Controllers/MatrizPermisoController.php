<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\Rol;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class MatrizPermisoController extends Controller
{
    /**
     * Muestra la matriz de permisos (módulos × acciones) por rol.
     */
    public function edit(Request $request): InertiaResponse
    {
        Gate::authorize('viewAny', Rol::class);

        return Inertia::render('roles/Matriz', [
            'roles' => Rol::orderBy('id_rol')->get(['id_rol', 'nombre', 'tipo_rol']),
            'permisosDisponibles' => Rol::PERMISOS_DISPONIBLES,
            'puedeGestionar' => $request->user()->can('asignarPermisos', Rol::class),
        ]);
    }

    /**
     * Guarda los permisos marcados para cada rol.
     *
     * Los roles de administrador se omiten porque tienen acceso total de forma implícita.
     */
    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('asignarPermisos', Rol::class);

        $data = $request->validate([
            'matriz' => ['required', 'array'],
            'matriz.*' => ['array'],
            'matriz.*.*' => ['string', Rule::in(Rol::PERMISOS_DISPONIBLES)],
        ]);

        DB::transaction(function () use ($data): void {
            foreach (Rol::findMany(array_keys($data['matriz'])) as $rol) {
                if ($rol->esAdministrador()) {
                    continue;
                }

                $anteriores = $rol->permisos;
                $nuevos = array_values($data['matriz'][$rol->id_rol]);

                if (array_diff($anteriores, $nuevos) === [] && array_diff($nuevos, $anteriores) === []) {
                    continue;
                }

                $rol->asignarPrivilegios($nuevos);

                BitacoraAuditoria::registrar('Actualizar', $rol, ['permisos' => $anteriores], ['permisos' => $rol->permisos]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La matriz de permisos fue actualizada.']);

        return back();
    }
}
