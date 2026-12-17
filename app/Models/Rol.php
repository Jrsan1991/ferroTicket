<?php

namespace App\Models;

use Database\Factories\RolFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id_rol
 * @property string $nombre
 * @property string $tipo_rol
 * @property string|null $descripcion
 * @property array<int, string>|null $permisos
 */
#[Table('roles', key: 'id_rol')]
#[Fillable([
    'nombre',
    'tipo_rol',
    'descripcion',
    'permisos',
])]
class Rol extends Model
{
    /** @use HasFactory<RolFactory> */
    use HasFactory;

    /**
     * Get the users that belong to this role.
     *
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'id_rol', 'id_rol');
    }

    /**
     * Replace the role permissions.
     *
     * @param  array<int, string>  $permisos
     */
    public function asignarPrivilegios(array $permisos): bool
    {
        return $this->update(['permisos' => array_values(array_unique($permisos))]);
    }

    /**
     * Determine if the role grants the given permission.
     */
    public function validarAutorizacion(string $permiso): bool
    {
        return in_array($permiso, $this->permisos ?? [], true) || $this->esAdministrador();
    }

    /**
     * Determine if the role is an administrator role.
     */
    public function esAdministrador(): bool
    {
        return $this->tipo_rol === 'Administrador';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'permisos' => 'array',
        ];
    }
}
