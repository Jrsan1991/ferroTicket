<?php

namespace App\Models;

use Database\Factories\AtractivoTuristicoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id_atractivo
 * @property int $id_ruta
 * @property int|null $id_usuario
 * @property string $nombre_emprendimiento
 * @property string $categoria
 * @property string $descripcion
 * @property bool $acreditado_oficial
 * @property-read RutaFerroviaria $ruta
 * @property-read Usuario|null $usuario
 */
#[Table('atractivos_turisticos', key: 'id_atractivo')]
#[Fillable([
    'id_ruta',
    'id_usuario',
    'nombre_emprendimiento',
    'categoria',
    'descripcion',
    'acreditado_oficial',
])]
class AtractivoTuristico extends Model
{
    /** @use HasFactory<AtractivoTuristicoFactory> */
    use HasFactory;

    /**
     * The model's default attribute values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'acreditado_oficial' => false,
    ];

    /**
     * Get the railway route this tourist attraction belongs to.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Get the user responsible for the venture, if any.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Scope the query to officially accredited attractions.
     *
     * @param  Builder<AtractivoTuristico>  $query
     */
    #[Scope]
    protected function acreditados(Builder $query): void
    {
        $query->where('acreditado_oficial', true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'acreditado_oficial' => 'boolean',
        ];
    }
}
