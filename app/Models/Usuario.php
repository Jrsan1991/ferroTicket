<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id_usuario
 * @property int $id_rol
 * @property string $nombre
 * @property string $apellido
 * @property string $identificacion
 * @property string|null $telefono
 * @property string|null $direccion
 * @property string|null $ciudad
 * @property string|null $pais
 * @property string|null $genero
 * @property Carbon|null $fecha_nacimiento
 * @property string $email
 * @property string $username
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $name
 * @property-read Rol $rol
 */
#[Table('usuarios', key: 'id_usuario')]
#[UseFactory(UsuarioFactory::class)]
#[Fillable([
    'id_rol',
    'nombre',
    'apellido',
    'identificacion',
    'telefono',
    'direccion',
    'ciudad',
    'pais',
    'genero',
    'fecha_nacimiento',
    'email',
    'username',
    'password',
])]
#[Hidden([
    'password',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'remember_token',
])]
#[Appends(['name'])]
class Usuario extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Obtiene el rol asignado al usuario.
     *
     * @return BelongsTo<Rol, $this>
     */
    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id_rol');
    }

    /**
     * Obtiene las reservas realizadas por el usuario.
     *
     * @return HasMany<Reserva, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene las notificaciones dentro de la aplicación enviadas al usuario.
     *
     * @return HasMany<Notificacion, $this>
     */
    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Determina si el rol del usuario concede el permiso indicado.
     */
    public function tienePermiso(string $permiso): bool
    {
        return $this->rol->validarAutorizacion($permiso);
    }

    /**
     * Determina si el usuario tiene un rol de administrador.
     */
    public function esAdministrador(): bool
    {
        return $this->rol->esAdministrador();
    }

    /**
     * Obtiene el nombre predeterminado de la clave foránea del modelo.
     *
     * Las tablas del framework como `passkeys` y `sessions` referencian a los usuarios mediante `user_id`,
     * mientras que los modelos de dominio declaran explícitamente `id_usuario` en sus relaciones.
     */
    public function getForeignKey(): string
    {
        return 'user_id';
    }

    /**
     * Obtiene el nombre completo del usuario.
     *
     * @return Attribute<string, never>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->nombre} {$this->apellido}"));
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
