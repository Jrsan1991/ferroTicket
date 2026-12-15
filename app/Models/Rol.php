<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    //
    protected $table = 'roles'; // Nombre de la tabla en la base de datos
    protected $primaryKey = 'id_rol'; // Nombre de la columna de la clave primaria
    protected $fillable = [
        'nombre',
        'tipo_rol',
        'descripcion',
        'permisos',
    ];

    public function usuarios()
    {
        return $this->hasMany(User::class, 'id_rol');
    }
}
