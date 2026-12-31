<?php

namespace App\Models;

use App\Concerns\TieneVigencia;
use Carbon\CarbonInterface;
use Database\Factories\TarifaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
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
    use HasFactory, TieneVigencia {
        tieneHistorial as protected empezoARegir;
    }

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
     * Categoría cuya tarifa sirve de base para calcular los descuentos.
     */
    public const TIPO_BASE = 'Adulto';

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
     * Indica si la tarifa ya rigió o se vendieron boletos con ella.
     */
    public function tieneHistorial(): bool
    {
        return $this->empezoARegir() || $this->boletos()->exists();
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
            ->latest('id_tarifa')
            ->first();
    }

    /**
     * Calcula cuánto paga una categoría en una ruta en la fecha del viaje.
     *
     * Toma el menor entre la tarifa propia de la categoría y la tarifa base con su
     * descuento de ley. El cálculo se hace en centavos y redondea hacia arriba la mitad.
     *
     * @return array{tarifa: Tarifa, precio_base: string, porcentaje: string, precio: string, centavos: int}|null
     */
    public static function cotizar(int $idRuta, string $tipoPasajero, CarbonInterface $fecha): ?array
    {
        $propia = static::vigentePara($idRuta, $tipoPasajero, $fecha);
        $cotizacion = $propia === null ? null : static::armarCotizacion($propia, self::aCentesimas($propia->precio), 0);

        if ($tipoPasajero === self::TIPO_BASE) {
            return $cotizacion;
        }

        $regla = ReglaDescuento::vigentePara($tipoPasajero, $fecha);
        $base = $regla === null ? null : static::vigentePara($idRuta, self::TIPO_BASE, $fecha);

        if ($regla === null || $base === null) {
            return $cotizacion;
        }

        $puntosBasicos = self::aCentesimas($regla->porcentaje);
        $conDescuento = intdiv(self::aCentesimas($base->precio) * (10000 - $puntosBasicos) + 5000, 10000);

        return $cotizacion !== null && $cotizacion['centavos'] < $conDescuento
            ? $cotizacion
            : static::armarCotizacion($base, $conDescuento, $puntosBasicos);
    }

    /**
     * Expresa como texto con dos decimales una cantidad entera de centésimas.
     */
    public static function desdeCentesimas(int $centesimas): string
    {
        return sprintf('%d.%02d', intdiv($centesimas, 100), $centesimas % 100);
    }

    /**
     * Convierte un decimal de dos cifras a centésimas enteras, sin arrastrar errores de coma flotante.
     */
    protected static function aCentesimas(string $valor): int
    {
        return (int) round((float) $valor * 100);
    }

    /**
     * Reúne los datos de una cotización.
     *
     * @return array{tarifa: Tarifa, precio_base: string, porcentaje: string, precio: string, centavos: int}
     */
    protected static function armarCotizacion(Tarifa $tarifa, int $centavos, int $puntosBasicos): array
    {
        return [
            'tarifa' => $tarifa,
            'precio_base' => $tarifa->precio,
            'porcentaje' => self::desdeCentesimas($puntosBasicos),
            'precio' => self::desdeCentesimas($centavos),
            'centavos' => $centavos,
        ];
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
