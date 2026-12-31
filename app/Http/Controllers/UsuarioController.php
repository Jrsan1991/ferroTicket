<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUsuarioRequest;
use App\Http\Requests\UpdateUsuarioRequest;
use App\Models\BitacoraAuditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class UsuarioController extends Controller
{
    /**
     * Muestra un listado paginado de los usuarios, filtrable por rol, estado y texto.
     */
    public function index(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Usuario::class);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'id_rol' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
        ]);

        $usuarios = Usuario::with('rol')
            ->withCount('reservas')
            ->filtrar($filtros)
            ->latest('id_usuario')
            ->paginate(10);

        if ($request->expectsJson()) {
            return response()->json($usuarios->withQueryString());
        }

        $autenticado = $request->user();

        return Inertia::render('usuarios/Index', [
            'usuarios' => $usuarios->withQueryString(),
            'filtros' => [
                'buscar' => $filtros['buscar'] ?? null,
                'id_rol' => $filtros['id_rol'] ?? null,
                'estado' => $filtros['estado'] ?? null,
            ],
            'resumen' => fn (): array => $this->resumen(),
            'roles' => fn () => Rol::query()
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
     * Muestra la ficha del usuario indicado.
     */
    public function show(Request $request, Usuario $usuario): JsonResponse|InertiaResponse
    {
        Gate::authorize('view', $usuario);

        $usuario->makeVisible('motivo_baja');

        if ($request->expectsJson()) {
            return response()->json($usuario->load('rol'));
        }

        $autenticado = $request->user();
        $puedeEditar = $autenticado->can('update', $usuario);
        $puedeCambiarRol = $puedeEditar && $autenticado->can('cambiarRol', $usuario);

        return Inertia::render('usuarios/Show', [
            'usuario' => $usuario->load(['rol', 'editor:id_usuario,nombre,apellido'])
                ->loadCount(['reservas', 'notificaciones']),
            'roles' => $puedeCambiarRol ? $this->rolesAsignables($autenticado) : [],
            'puedeListar' => $autenticado->can('viewAny', Usuario::class),
            'puedeEditar' => $puedeEditar,
            'puedeCambiarRol' => $puedeCambiarRol,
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
            'puedeCambiarRol' => $request->user()->can('cambiarRol', $usuario),
        ]);
    }

    /**
     * Almacena un nuevo usuario.
     */
    public function store(StoreUsuarioRequest $request): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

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
     *
     * Cambiar el rol de una cuenta existente está reservado a los administradores.
     */
    public function update(UpdateUsuarioRequest $request, Usuario $usuario): JsonResponse|RedirectResponse
    {
        $data = $request->validated();

        $idRolAnterior = $usuario->id_rol;
        $rolNuevo = isset($data['id_rol']) && (int) $data['id_rol'] !== $idRolAnterior
            ? Rol::whereKey($data['id_rol'])->firstOrFail()
            : null;

        if ($rolNuevo) {
            Gate::authorize('cambiarRol', $usuario);
            Gate::authorize('asignarRol', [Usuario::class, $rolNuevo]);
        }

        $usuario->update($data);

        if ($rolNuevo) {
            BitacoraAuditoria::registrar('Actualizar', $usuario, ['id_rol' => $idRolAnterior], ['id_rol' => $rolNuevo->id_rol]);
        }

        if ($request->expectsJson()) {
            return response()->json($usuario->load('rol'));
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $rolNuevo
                ? "El rol de {$usuario->name} ahora es {$rolNuevo->nombre}."
                : "Los datos de {$usuario->name} fueron actualizados correctamente.",
        ]);

        return to_route('usuarios.show', $usuario);
    }

    /**
     * Da de baja la cuenta indicada sin eliminarla, para conservar su historial.
     */
    public function destroy(Request $request, Usuario $usuario): JsonResponse|RedirectResponse
    {
        Gate::authorize('delete', $usuario);

        $data = $request->validate([
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        $usuario->desactivar($data['motivo']);

        BitacoraAuditoria::registrar('Desactivar', $usuario, ['activo' => true], ['activo' => false, 'motivo_baja' => $data['motivo']]);

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'Usuario desactivado']);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "La cuenta de {$usuario->name} fue desactivada.",
        ]);

        return back(fallback: route('usuarios.index'));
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
     * Obtiene las cifras generales del padrón de usuarios, sin aplicar los filtros del listado.
     *
     * @return array{total: int, activos: int, administradores: int, verificados: int, conReservas: int}
     */
    protected function resumen(): array
    {
        return [
            'total' => Usuario::count(),
            'activos' => Usuario::where('activo', true)->count(),
            'administradores' => Usuario::whereRelation('rol', 'tipo_rol', 'Administrador')->count(),
            'verificados' => Usuario::whereNotNull('email_verified_at')->count(),
            'conReservas' => Usuario::has('reservas')->count(),
        ];
    }
}
