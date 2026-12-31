<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Permiso del catálogo, identificado por la clave "módulo.acción".
 *
 * @property int $id_permiso
 * @property string $clave
 * @property string $modulo
 * @property string $accion
 */
#[Table('permisos', key: 'id_permiso')]
#[Fillable(['clave', 'modulo', 'accion'])]
class Permiso extends Model
{
    /**
     * Obtiene los roles que conceden este permiso.
     *
     * @return BelongsToMany<Rol, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'rol_permiso', 'id_permiso', 'id_rol');
    }

    /**
     * Obtiene el permiso de la clave indicada, creándolo si todavía no está en el catálogo.
     */
    public static function deClave(string $clave): self
    {
        return static::firstOrCreate(
            ['clave' => $clave],
            ['modulo' => Str::before($clave, '.'), 'accion' => Str::after($clave, '.')],
        );
    }
}
