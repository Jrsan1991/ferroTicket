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
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activa' => true,
    ];

    /**
     * Tipos de pasajero a los que puede aplicarse una tarifa.
     *
     * @var array<int, string>
     */
    public const TIPOS_PASAJERO = ['Adulto', 'Nino', 'Tercera edad', 'Discapacidad', 'Estudiante'];

    /**
     * Obtiene la ruta ferroviaria a la que aplica esta tarifa.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene los boletos vendidos con esta tarifa.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_tarifa', 'id_tarifa');
    }

    /**
     * Filtra la consulta para incluir únicamente las tarifas activas vigentes en la fecha indicada.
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
     * Busca la tarifa más reciente vigente para la ruta, el tipo de pasajero y la fecha indicados.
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
     * Obtiene los atributos que deben convertirse de tipo.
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
