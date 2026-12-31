<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UsuarioController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Muestra un listado de los usuarios.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Usuario::class);

        if ($request->expectsJson()) {
            return response()->json(Usuario::with('rol')->get());
        }

        $autenticado = $request->user();

        return Inertia::render('usuarios/Index', [
            'usuarios' => Usuario::with('rol')
                ->withCount('reservas')
                ->latest('id_usuario')
                ->get(),
            'roles' => Rol::query()
                ->orderBy('nombre')
                ->get(['id_rol', 'nombre', 'tipo_rol']),
            'permisos' => [
                'crear' => $autenticado->can('create', Usuario::class),
                'editar' => $autenticado->tienePermiso('usuarios.editar'),
                'eliminar' => $autenticado->tienePermiso('usuarios.eliminar'),
                'esAdministrador' => $autenticado->esAdministrador(),
            ],
        ]);
    }

    /**
     * Muestra el formulario para registrar un nuevo usuario.
     */
    public function create(Request $request): InertiaResponse
    {
        Gate::authorize('create', Usuario::class);

        return Inertia::render('usuarios/Create', [
            'roles' => $this->rolesAsignables($request->user()),
        ]);
    }

    /**
     * Muestra el usuario indicado.
     */
    public function show(Request $request, Usuario $usuario): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $usuario);

        if ($request->expectsJson()) {
            return response()->json($usuario->load('rol'));
        }

        $autenticado = $request->user();

        return Inertia::render('usuarios/Show', [
            'usuario' => $usuario->load('rol')->loadCount(['reservas', 'notificaciones']),
            'puedeListar' => $autenticado->can('viewAny', Usuario::class),
            'puedeEditar' => $autenticado->can('update', $usuario),
            'puedeEliminar' => $autenticado->can('delete', $usuario),
        ]);
    }

    /**
     * Muestra el formulario para editar el usuario indicado.
     */
    public function edit(Request $request, Usuario $usuario): InertiaResponse
    {
        Gate::authorize('update', $usuario);

        return Inertia::render('usuarios/Edit', [
            'usuario' => $usuario->load('rol'),
            'roles' => $this->rolesAsignables($request->user()),
        ]);
    }

    /**
     * Almacena un nuevo usuario.
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        Gate::authorize('create', Usuario::class);

        $data = $request->validate([
            ...$this->profileRules(),
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'identificacion' => $this->identificacionRules(),
            ...$this->datosPersonalesRules(),
            'password' => $this->passwordRules(),
        ]);

        Gate::authorize('asignarRol', [Usuario::class, Rol::whereKey($data['id_rol'])->firstOrFail()]);

        $usuario = Usuario::create($data)->load('rol');

        if ($request->expectsJson()) {
            return response()->json($usuario, 201);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "El usuario {$usuario->name} fue creado correctamente.",
        ]);

        return to_route('usuarios.show', $usuario);
    }

    /**
     * Actualiza el usuario indicado.
     */
    public function update(Request $request, Usuario $usuario): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $usuario);

        $data = $request->validate([
            'nombre' => ['sometimes', ...$this->nameRules()],
            'apellido' => ['sometimes', ...$this->nameRules()],
            'email' => ['sometimes', ...$this->emailRules($usuario->id_usuario)],
            'username' => ['sometimes', ...$this->usernameRules($usuario->id_usuario)],
            'id_rol' => ['sometimes', 'required', 'integer', 'exists:roles,id_rol'],
            'identificacion' => ['sometimes', ...$this->identificacionRules($usuario->id_usuario)],
            ...$this->datosPersonalesRules(),
            'password' => ['sometimes', ...$this->passwordRules()],
        ]);

        if (isset($data['id_rol'])) {
            Gate::authorize('asignarRol', [Usuario::class, Rol::whereKey($data['id_rol'])->firstOrFail()]);
        }

        $usuario->update($data);

        if ($request->expectsJson()) {
            return response()->json($usuario->load('rol'));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Los datos de {$usuario->name} fueron actualizados correctamente.",
        ]);

        return to_route('usuarios.show', $usuario);
    }

    /**
     * Elimina el usuario indicado.
     */
    public function destroy(Request $request, Usuario $usuario): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $usuario);

        if ($usuario->reservas()->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['mensaje' => 'El usuario tiene reservas asociadas'], 409);
            }

            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'No se puede eliminar el usuario porque tiene reservas asociadas.',
            ]);

            return back();
        }

        $usuario->delete();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Usuario eliminado']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'El usuario fue eliminado correctamente.',
        ]);

        return to_route('usuarios.index');
    }

    /**
     * Obtiene los roles que el usuario autenticado está autorizado a asignar.
     *
     * @return Collection<int, Rol>
     */
    protected function rolesAsignables(Usuario $autenticado): Collection
    {
        return Rol::query()
            ->orderBy('nombre')
            ->get()
            ->filter(fn (Rol $rol): bool => $autenticado->can('asignarRol', [Usuario::class, $rol]))
            ->values();
    }

    /**
     * Obtiene las reglas de validación para los campos opcionales de datos personales.
     *
     * @return array<string, array<int, string>>
     */
    protected function datosPersonalesRules(): array
    {
        return [
            'telefono' => ['nullable', 'string', 'max:20'],
            'direccion' => ['nullable', 'string', 'max:100'],
            'ciudad' => ['nullable', 'string', 'max:60'],
            'pais' => ['nullable', 'string', 'max:60'],
            'genero' => ['nullable', 'string', 'max:20'],
            'fecha_nacimiento' => ['nullable', 'date', 'before:today'],
        ];
    }
}
