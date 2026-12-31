<?php

namespace Database\Factories;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    /**
     * La contraseña actual utilizada por la fábrica.
     */
    protected static ?string $password;

    /**
     * Define el estado predeterminado del modelo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id_rol' => Rol::factory(),
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'identificacion' => fake()->unique()->numerify('##########'),
            'email' => fake()->unique()->safeEmail(),
            'username' => str_replace('.', '_', fake()->unique()->userName()),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Las cuentas de prueba ya han aceptado la política de datos, como las registradas desde el sitio.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Usuario $usuario): void {
            $usuario->consentimientos()->create(['version' => config('lopdp.version'), 'aceptado_en' => now()]);
        });
    }

    /**
     * Indica que la cuenta todavía no ha aceptado la política de datos.
     */
    public function sinConsentimiento(): static
    {
        return $this->afterCreating(fn (Usuario $usuario) => $usuario->consentimientos()->delete());
    }

    /**
     * Indica que el correo electrónico del modelo no debe estar verificado.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indica que la cuenta fue dada de baja.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'activo' => false,
            'fecha_baja' => now(),
            'motivo_baja' => 'Baja de prueba',
        ]);
    }

    /**
     * Indica que el usuario tiene un rol de administrador.
     */
    public function administrador(): static
    {
        return $this->state(fn (array $attributes) => [
            'id_rol' => Rol::factory()->administrador(),
        ]);
    }

    /**
     * Indica que el rol del usuario otorga los permisos indicados.
     *
     * @param  array<int, string>  $permisos
     */
    public function conPermisos(array $permisos): static
    {
        return $this->state(fn (array $attributes) => [
            'id_rol' => Rol::factory()->conPermisos($permisos),
        ]);
    }

    /**
     * Indica que el modelo tiene configurada la autenticación de dos factores.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
