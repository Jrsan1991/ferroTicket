<?php

namespace App\Models;

use Database\Factories\AtractivoTuristicoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id_atractivo
 * @property int $id_ruta
 * @property string $nombre
 * @property string|null $descripcion
 * @property string|null $ubicacion
 * @property string|null $tipo_atractivo
 * @property string $estado
 */
#[Table('atractivos_turisticos', key: 'id_atractivo')]
#[Fillable([
    'id_ruta',
    'nombre',
    'descripcion',
    'ubicacion',
    'tipo_atractivo',
    'estado',
])]
class AtractivoTuristico extends Model
{
    /** @use HasFactory<AtractivoTuristicoFactory> */
    use HasFactory;

    /**
     * Get the railway route this tourist attraction belongs to.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }
}
