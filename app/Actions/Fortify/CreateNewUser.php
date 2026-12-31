<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Valida y crea un usuario recién registrado.
     *
     * Los usuarios autorregistrados reciben el rol predeterminado "Turista" y queda
     * constancia de que aceptaron la política de protección de datos.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): Usuario
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'identificacion' => $this->identificacionRules(),
            'password' => $this->passwordRules(),
            'consentimiento' => ['accepted'],
        ])->validate();

        $rolTurista = Rol::firstOrCreate(
            ['nombre' => 'Turista'],
            [
                'tipo_rol' => 'Turista',
                'descripcion' => 'Usuario registrado desde el sitio web',
                'permisos' => [],
            ]
        );

        return DB::transaction(function () use ($input, $rolTurista): Usuario {
            $usuario = Usuario::create([
                'id_rol' => $rolTurista->id_rol,
                'nombre' => $input['nombre'],
                'apellido' => $input['apellido'],
                'identificacion' => $input['identificacion'],
                'email' => $input['email'],
                'username' => $input['username'],
                'password' => $input['password'],
            ]);

            $usuario->registrarConsentimiento(request());

            return $usuario;
        });
    }
}
