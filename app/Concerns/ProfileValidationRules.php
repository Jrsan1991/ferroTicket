<?php

namespace App\Concerns;

use App\Models\Usuario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Obtiene las reglas de validación utilizadas para validar perfiles de usuario.
     *
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $id_usuario = null): array
    {
        return [
            'nombre' => $this->nameRules(),
            'apellido' => $this->nameRules(),
            'email' => $this->emailRules($id_usuario),
            'username' => $this->usernameRules($id_usuario),
        ];
    }

    /**
     * Obtiene las reglas de validación para los nombres y apellidos.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:60'];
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

    /**
     * Obtiene las reglas de validación utilizadas para validar los números de identificación del usuario.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function identificacionRules(?int $id_usuario = null): array
    {
        return [
            'required',
            'string',
            'max:10',
            $id_usuario === null
                ? Rule::unique(Usuario::class)
                : Rule::unique(Usuario::class)->ignore($id_usuario, 'id_usuario'),
        ];
    }

    /**
     * Obtiene las reglas de validación utilizadas para validar los nombres de acceso (username).
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function usernameRules(?int $id_usuario = null): array
    {
        return [
            'required',
            'string',
            'alpha_dash',
            'max:60',
            $id_usuario === null
                ? Rule::unique(Usuario::class)
                : Rule::unique(Usuario::class)->ignore($id_usuario, 'id_usuario'),
        ];
    }

    /**
     * Obtiene las reglas de validación utilizadas para validar los correos electrónicos del usuario.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $id_usuario = null): array
    {
        return [
            'required',
            'string',
            'email',
            'max:255',
            $id_usuario === null
                ? Rule::unique(Usuario::class)
                : Rule::unique(Usuario::class)->ignore($id_usuario, 'id_usuario'),
        ];
    }

    /**
     * Normaliza el correo como lo hace el inicio de sesión, para que no existan duplicados por mayúsculas.
     */
    protected function emailNormalizado(mixed $email): mixed
    {
        return config('fortify.lowercase_usernames') && is_string($email) ? Str::lower($email) : $email;
    }
}
