<?php

namespace App\Http\Controllers;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UsuarioController extends Controller
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Muestra un listado de los usuarios.
     */
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Usuario::class);

        return response()->json(Usuario::with('rol')->get());
    }

    /**
     * Muestra el usuario indicado.
     */
    public function show(Usuario $usuario): JsonResponse
    {
        Gate::authorize('view', $usuario);

        return response()->json($usuario->load('rol'));
    }

    /**
     * Almacena un nuevo usuario.
     */
    public function store(Request $request): JsonResponse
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

        return response()->json(Usuario::create($data)->load('rol'), 201);
    }

    /**
     * Actualiza el usuario indicado.
     */
    public function update(Request $request, Usuario $usuario): JsonResponse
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

        return response()->json($usuario->load('rol'));
    }

    /**
     * Elimina el usuario indicado.
     */
    public function destroy(Usuario $usuario): JsonResponse
    {
        Gate::authorize('delete', $usuario);

        if ($usuario->reservas()->exists()) {
            return response()->json(['mensaje' => 'El usuario tiene reservas asociadas'], 409);
        }

        $usuario->delete();

        return response()->json(['mensaje' => 'Usuario eliminado']);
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
