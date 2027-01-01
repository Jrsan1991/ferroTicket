<?php

namespace App\Models;

use Database\Factories\IncidenciaOperativaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id_incidencia
 * @property int|null $id_viaje
 * @property int|null $id_usuario
 * @property string $tipo_incidencia
 * @property string $descripcion
 * @property string $nivel_gravedad
 * @property string $estado_incidencia
 * @property Carbon $fecha_reporte
 * @property Carbon|null $fecha_resolucion
 * @property string $tipo_contingencia
 * @property int|null $minutos_retraso
 * @property string|null $acciones
 */
#[Table('incidencias_operativas', key: 'id_incidencia')]
#[Fillable([
    'id_viaje',
    'id_usuario',
    'tipo_incidencia',
    'descripcion',
    'nivel_gravedad',
    'estado_incidencia',
    'fecha_reporte',
    'fecha_resolucion',
    'tipo_contingencia',
    'minutos_retraso',
    'acciones',
])]
class IncidenciaOperativa extends Model
{
    /** @use HasFactory<IncidenciaOperativaFactory> */
    use HasFactory;

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'nivel_gravedad' => 'Media',
        'estado_incidencia' => 'Abierta',
        'tipo_contingencia' => 'Novedad',
    ];

    /**
     * Lo que puede pasarle a la salida: nada, sale más tarde o no sale.
     *
     * @var list<string>
     */
    public const CONTINGENCIAS = ['Novedad', 'Retraso', 'Cancelacion'];

    /**
     * Los boletos a los que alcanzó la contingencia cuando se registró.
     *
     * @return BelongsToMany<Boleto, $this>
     */
    public function boletosAfectados(): BelongsToMany
    {
        return $this->belongsToMany(Boleto::class, 'incidencia_boletos', 'id_incidencia', 'id_boleto');
    }

    /**
     * Obtiene el viaje afectado por la incidencia.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene el usuario que reportó la incidencia.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Filtra la consulta para incluir únicamente las incidencias aún no resueltas.
     *
     * @param  Builder<IncidenciaOperativa>  $query
     */
    #[Scope]
    protected function abiertas(Builder $query): void
    {
        $query->where('estado_incidencia', '!=', 'Resuelta');
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'datetime',
            'fecha_resolucion' => 'datetime',
        ];
    }
}
