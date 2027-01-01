<?php

namespace App\Models;

use Database\Factories\RolFactory;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id_rol
 * @property string $nombre
 * @property string $tipo_rol
 * @property string|null $descripcion
 * @property array<int, string> $permisos Claves de los permisos, guardadas en `rol_permiso`.
 * @property-read Collection<int, Permiso> $permisosAsignados
 */
#[Table('roles', key: 'id_rol')]
#[Fillable([
    'nombre',
    'tipo_rol',
    'descripcion',
    'permisos',
])]
#[Appends(['permisos'])]
#[Hidden(['permisosAsignados'])]
class Rol extends Model
{
    /** @use HasFactory<RolFactory> */
    use HasFactory;

    /**
     * Relaciones que siempre se cargan junto al rol.
     *
     * @var list<string>
     */
    protected $with = ['permisosAsignados'];

    /**
     * Permisos asignados que todavía no se han guardado.
     *
     * @var array<int, string>|null
     */
    private ?array $permisosPendientes = null;

    /**
     * Catálogo de permisos que pueden asignarse a un rol.
     *
     * @var array<int, string>
     */
    public const PERMISOS_DISPONIBLES = [
        'usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.eliminar',
        'roles.ver', 'bitacora.ver',
        'rutas.crear', 'rutas.editar', 'rutas.eliminar',
        'reservas.ver', 'reservas.editar',
        'boletos.ver', 'boletos.anular',
        'pagos.ver', 'pagos.registrar', 'pagos.editar', 'pagos.reembolsar',
        'validaciones.ver', 'validaciones.registrar',
        'viajes.crear', 'viajes.editar', 'viajes.eliminar',
        'tarifas.crear', 'tarifas.editar', 'tarifas.eliminar',
        'incidencias.ver', 'incidencias.crear', 'incidencias.editar', 'incidencias.eliminar',
        'notificaciones.enviar',
        'atractivos.crear', 'atractivos.editar', 'atractivos.eliminar', 'atractivos.acreditar',
        'ventas.registrar', 'reservas.grupales',
        'reportes.ver', 'reportes.exportar',
        'bitacora.exportar', 'alertas.ver', 'alertas.gestionar',
    ];

    /**
     * Obtiene los usuarios que pertenecen a este rol.
     *
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'id_rol', 'id_rol');
    }

    /**
     * Obtiene los permisos concedidos al rol.
     *
     * @return BelongsToMany<Permiso, $this>
     */
    public function permisosAsignados(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permiso', 'id_rol', 'id_permiso')
            ->orderBy('permisos.id_permiso');
    }

    /**
     * Guarda el rol y, después, los permisos que se le hayan asignado.
     *
     * No se usa un evento del modelo porque los seeders los desactivan.
     *
     * @param  array<string, mixed>  $options
     */
    public function save(array $options = []): bool
    {
        $rolNuevo = ! $this->exists;

        if (! parent::save($options)) {
            return false;
        }

        if ($this->permisosPendientes !== null) {
            $cambios = $this->permisosAsignados()->sync(array_map(
                fn (string $clave): int => Permiso::deClave($clave)->id_permiso,
                $this->permisosPendientes,
            ));

            $this->permisosPendientes = null;
            $this->unsetRelation('permisosAsignados');

            if (! $rolNuevo && ($cambios['attached'] !== [] || $cambios['detached'] !== [])) {
                $this->touch();
            }
        }

        return true;
    }

    /**
     * Reemplaza los permisos del rol.
     *
     * @param  array<int, string>  $permisos
     */
    public function asignarPrivilegios(array $permisos): bool
    {
        return $this->update(['permisos' => array_values(array_unique($permisos))]);
    }

    /**
     * Determina si el rol concede el permiso indicado.
     */
    public function validarAutorizacion(string $permiso): bool
    {
        return $this->esAdministrador() || in_array($permiso, $this->permisos, true);
    }

    /**
     * Determina si el rol corresponde a un rol de administrador.
     */
    public function esAdministrador(): bool
    {
        return $this->tipo_rol === 'Administrador';
    }

    /**
     * Expone los permisos del rol como una lista de claves.
     *
     * @return Attribute<array<int, string>, array<int, string>|null>
     */
    protected function permisos(): Attribute
    {
        return Attribute::make(
            get: fn (): array => $this->permisosPendientes ?? $this->permisosAsignados->pluck('clave')->all(),
            set: function (?array $permisos): array {
                $this->permisosPendientes = array_values(array_unique($permisos ?? []));

                return [];
            },
        );
    }
}
