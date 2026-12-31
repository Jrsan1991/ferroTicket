<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Usuario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUsuarioRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Determina si el usuario puede modificar la cuenta indicada.
     *
     * También protege la validación en tiempo real, cuyas peticiones no llegan al controlador.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->usuarioObjetivo()) ?? false;
    }

    /**
     * Obtiene las reglas de validación que aplican a la solicitud.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $idUsuario = $this->usuarioObjetivo()->id_usuario;

        return [
            'nombre' => ['sometimes', ...$this->nameRules()],
            'apellido' => ['sometimes', ...$this->nameRules()],
            'email' => ['sometimes', ...$this->emailRules($idUsuario)],
            'username' => ['sometimes', ...$this->usernameRules($idUsuario)],
            'id_rol' => ['sometimes', 'required', 'integer', 'exists:roles,id_rol'],
            'identificacion' => ['sometimes', ...$this->identificacionRules($idUsuario)],
            ...$this->datosPersonalesRules(),
            'password' => ['sometimes', ...$this->passwordRules()],
        ];
    }

    /**
     * Prepara los datos para la validación.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => $this->emailNormalizado($this->input('email'))]);
        }
    }

    /**
     * Obtiene la cuenta resuelta por la ruta.
     */
    private function usuarioObjetivo(): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $this->route('usuario');

        return $usuario;
    }
}
