<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Usuario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreUsuarioRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Determina si el usuario puede registrar cuentas.
     *
     * También protege la validación en tiempo real, cuyas peticiones no llegan al controlador.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Usuario::class) ?? false;
    }

    /**
     * Obtiene las reglas de validación que aplican a la solicitud.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules(),
            'id_rol' => ['required', 'integer', 'exists:roles,id_rol'],
            'identificacion' => $this->identificacionRules(),
            ...$this->datosPersonalesRules(),
            'password' => $this->passwordRules(),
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
}
