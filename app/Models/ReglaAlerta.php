<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Umbral configurable de una detección: cuántas veces en cuántos minutos dispara una alerta.
 *
 * @property int $id_regla
 * @property string $clave
 * @property string $nombre
 * @property string $descripcion
 * @property int $umbral
 * @property int $ventana_minutos
 * @property string $severidad
 * @property bool $activa
 */
#[Table('reglas_alerta', key: 'id_regla')]
#[Fillable(['clave', 'nombre', 'descripcion', 'umbral', 'ventana_minutos', 'severidad', 'activa'])]
class ReglaAlerta extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'umbral' => 'integer',
            'ventana_minutos' => 'integer',
            'activa' => 'boolean',
        ];
    }
}
