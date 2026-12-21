<?php

namespace App\Concerns;

use App\Models\Usuario;
use Illuminate\Contracts\Validation\ValidationRule;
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
     * Obtiene las reglas de validación utilizadas para validar nombres de usuario.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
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
}
