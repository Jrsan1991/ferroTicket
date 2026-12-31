<?php

namespace App\Models;

use Database\Factories\UsuarioFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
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
 * @property bool $activo
 * @property Carbon|null $fecha_baja
 * @property string|null $motivo_baja
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $name
 * @property-read Rol $rol
 * @property-read Usuario|null $editor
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
    'motivo_baja',
])]
#[Appends(['name'])]
class Usuario extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UsuarioFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Valores iniciales de la cuenta, disponibles antes de recargarla desde la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activo' => true,
    ];

    /**
     * Registra quién hizo la última modificación de la cuenta.
     */
    protected static function booted(): void
    {
        static::saving(function (Usuario $usuario): void {
            // La renovación del token "recordarme" desactiva las marcas de tiempo y no es una edición.
            if ($usuario->usesTimestamps() && $usuario->isDirty()) {
                $usuario->updated_by = Auth::user()?->id_usuario;
            }
        });
    }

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
     * Obtiene el usuario que modificó la cuenta por última vez.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'updated_by', 'id_usuario');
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
     * Obtiene las aceptaciones de la política de protección de datos.
     *
     * @return HasMany<ConsentimientoLopdp, $this>
     */
    public function consentimientos(): HasMany
    {
        return $this->hasMany(ConsentimientoLopdp::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Determina si ya aceptó la versión vigente de la política de protección de datos.
     */
    public function haAceptadoPolitica(): bool
    {
        return $this->consentimientos()->where('version', config('lopdp.version'))->exists();
    }

    /**
     * Guarda la aceptación de la política vigente con su fecha y el origen de la petición.
     */
    public function registrarConsentimiento(Request $request): ConsentimientoLopdp
    {
        return $this->consentimientos()->firstOrCreate(
            ['version' => config('lopdp.version')],
            [
                'direccion_ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
                'aceptado_en' => now(),
            ],
        );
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
     * Determina si compra como agencia autorizada a vender cupos en grupo.
     */
    public function esAgencia(): bool
    {
        return ! $this->esAdministrador() && $this->tienePermiso('reservas.grupales');
    }

    /**
     * Cuántos pasajeros puede incluir en una sola orden.
     */
    public function maximoPasajeros(): int
    {
        return (int) config($this->tienePermiso('reservas.grupales') || $this->tienePermiso('ventas.registrar')
            ? 'ferrocarril.max_pasajeros_grupo'
            : 'ferrocarril.max_pasajeros');
    }

    /**
     * Determina si la cuenta debe confirmar un segundo factor para usar la aplicación.
     */
    public function requiereSegundoFactor(): bool
    {
        return config('auth.mfa.activo') && in_array($this->rol->tipo_rol, config('auth.mfa.tipos_rol'), true);
    }

    /**
     * Da de baja la cuenta sin eliminarla, para conservar su historial.
     */
    public function desactivar(string $motivo): bool
    {
        return $this->forceFill([
            'activo' => false,
            'fecha_baja' => now(),
            'motivo_baja' => $motivo,
        ])->save();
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
     * Filtra las cuentas por rol, estado y texto libre; todos los criterios deben cumplirse.
     *
     * Cada palabra del texto debe aparecer en algún dato de la cuenta o en el nombre de su rol.
     *
     * @param  Builder<Usuario>  $query
     * @param  array{buscar?: string|null, id_rol?: int|string|null, estado?: string|null}  $filtros
     */
    #[Scope]
    protected function filtrar(Builder $query, array $filtros): void
    {
        $query
            ->when($filtros['id_rol'] ?? null, fn (Builder $query, int|string $idRol) => $query->where('id_rol', $idRol))
            ->when($filtros['estado'] ?? null, fn (Builder $query, string $estado) => $query->where('activo', $estado === 'activo'));

        foreach (Str::of($filtros['buscar'] ?? '')->squish()->explode(' ')->filter(fn (string $palabra): bool => $palabra !== '') as $palabra) {
            // Los comodines de LIKE se escapan para buscarlos como texto (los nombres de usuario usan "_").
            $patron = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $palabra).'%';

            $query->where(function (Builder $query) use ($patron): void {
                foreach (['nombre', 'apellido', 'email', 'username', 'identificacion', 'ciudad'] as $columna) {
                    $query->orWhereRaw("{$columna} like ? escape '!'", [$patron]);
                }

                $query->orWhereHas('rol', fn (Builder $rol) => $rol->whereRaw("nombre like ? escape '!'", [$patron]));
            });
        }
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
            'activo' => 'boolean',
            'fecha_baja' => 'datetime',
            'updated_by' => 'integer',
        ];
    }
}
