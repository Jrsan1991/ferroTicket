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
     * Obtiene los usuarios que pertenecen a este rol.
     *
     * @return HasMany<Usuario, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'id_rol', 'id_rol');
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
        return in_array($permiso, $this->permisos ?? [], true) || $this->esAdministrador();
    }

    /**
     * Determina si el rol corresponde a un rol de administrador.
     */
    public function esAdministrador(): bool
    {
        return $this->tipo_rol === 'Administrador';
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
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
