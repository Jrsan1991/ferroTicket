<?php

namespace App\Models;

use App\Concerns\TieneVigencia;
use Carbon\CarbonInterface;
use Database\Factories\ReglaDescuentoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Descuento de ley que se aplica sobre la tarifa base (Adulto) de cada ruta.
 *
 * @property int $id_regla
 * @property string $tipo_pasajero
 * @property string $porcentaje
 * @property string|null $requisito
 * @property Carbon $fecha_inicio_vigencia
 * @property Carbon|null $fecha_fin_vigencia
 * @property bool $activa
 */
#[Table('reglas_descuento', key: 'id_regla')]
#[Fillable([
    'tipo_pasajero',
    'porcentaje',
    'requisito',
    'fecha_inicio_vigencia',
    'fecha_fin_vigencia',
    'activa',
])]
class ReglaDescuento extends Model
{
    /** @use HasFactory<ReglaDescuentoFactory> */
    use HasFactory, TieneVigencia;

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activa' => true,
    ];

    /**
     * Categorías que pueden tener un descuento sobre la tarifa base.
     *
     * @return list<string>
     */
    public static function categorias(): array
    {
        return array_values(array_diff(Tarifa::TIPOS_PASAJERO, [Tarifa::TIPO_BASE]));
    }

    /**
     * Busca la regla más reciente vigente para la categoría en la fecha indicada.
     */
    public static function vigentePara(string $tipoPasajero, CarbonInterface $fecha): ?self
    {
        return static::query()
            ->where('tipo_pasajero', $tipoPasajero)
            ->vigentes($fecha)
            ->latest('fecha_inicio_vigencia')
            ->latest('id_regla')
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
            'porcentaje' => 'decimal:2',
            'fecha_inicio_vigencia' => 'date',
            'fecha_fin_vigencia' => 'date',
            'activa' => 'boolean',
        ];
    }
}
