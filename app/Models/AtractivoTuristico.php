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
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'acreditado_oficial' => false,
    ];

    /**
     * Obtiene la ruta ferroviaria a la que pertenece este atractivo turístico.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene el usuario responsable del emprendimiento, si existe.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Filtra la consulta para incluir únicamente los atractivos acreditados oficialmente.
     *
     * @param  Builder<AtractivoTuristico>  $query
     */
    #[Scope]
    protected function acreditados(Builder $query): void
    {
        $query->where('acreditado_oficial', true);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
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
