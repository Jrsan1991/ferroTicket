<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\TarifaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id_tarifa
 * @property int $id_ruta
 * @property string $tipo_pasajero
 * @property string $precio
 * @property Carbon $fecha_inicio_vigencia
 * @property Carbon|null $fecha_fin_vigencia
 * @property bool $activa
 */
#[Table('tarifas', key: 'id_tarifa')]
#[Fillable([
    'id_ruta',
    'tipo_pasajero',
    'precio',
    'fecha_inicio_vigencia',
    'fecha_fin_vigencia',
    'activa',
])]
class Tarifa extends Model
{
    /** @use HasFactory<TarifaFactory> */
    use HasFactory;

    /**
     * The model's default attribute values, matching the database defaults.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activa' => true,
    ];

    /**
     * The passenger types a fare can apply to.
     *
     * @var array<int, string>
     */
    public const TIPOS_PASAJERO = ['Adulto', 'Nino', 'Tercera edad', 'Discapacidad', 'Estudiante'];

    /**
     * Get the railway route this fare applies to.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Get the tickets sold with this fare.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_tarifa', 'id_tarifa');
    }

    /**
     * Scope the query to active fares valid on the given date.
     *
     * @param  Builder<Tarifa>  $query
     */
    #[Scope]
    protected function vigentes(Builder $query, ?CarbonInterface $fecha = null): void
    {
        $fecha = ($fecha ?? now())->toDateString();

        $query->where('activa', true)
            ->whereDate('fecha_inicio_vigencia', '<=', $fecha)
            ->where(fn (Builder $query) => $query
                ->whereNull('fecha_fin_vigencia')
                ->orWhereDate('fecha_fin_vigencia', '>=', $fecha));
    }

    /**
     * Find the most recent fare valid for the route, passenger type and date.
     */
    public static function vigentePara(int $idRuta, string $tipoPasajero, CarbonInterface $fecha): ?self
    {
        return static::query()
            ->where('id_ruta', $idRuta)
            ->where('tipo_pasajero', $tipoPasajero)
            ->vigentes($fecha)
            ->latest('fecha_inicio_vigencia')
            ->first();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'precio' => 'decimal:2',
            'fecha_inicio_vigencia' => 'date',
            'fecha_fin_vigencia' => 'date',
            'activa' => 'boolean',
        ];
    }
}
