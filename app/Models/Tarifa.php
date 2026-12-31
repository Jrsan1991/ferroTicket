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
     * Nombre de una categoría tal como se muestra al público.
     */
    public static function etiquetaTipo(string $tipo): string
    {
        return $tipo === 'Nino' ? 'Niño' : $tipo;
    }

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
     * Precio de cada categoría para quien compra, con el requisito del descuento si lo tiene.
     *
     * @return array<int, array{tipo_pasajero: string, precio: string, porcentaje: string, requisito: string|null}>
     */
    public static function categoriasALaVenta(int $idRuta, CarbonInterface $fecha): array
    {
        $requisitos = ReglaDescuento::query()->vigentes($fecha)->pluck('requisito', 'tipo_pasajero');
        $categorias = [];

        foreach (static::cotizarCategorias($idRuta, $fecha) as $tipo => $cotizacion) {
            $categorias[] = [
                'tipo_pasajero' => $tipo,
                'precio' => $cotizacion['precio'],
                'porcentaje' => $cotizacion['porcentaje'],
                'requisito' => $requisitos->get($tipo),
            ];
        }

        return $categorias;
    }

    /**
     * Calcula cuánto paga una categoría en una ruta en la fecha del viaje.
     *
     * @return array{tarifa: Tarifa, precio_base: string, porcentaje: string, precio: string, centavos: int}|null
     */
    public static function cotizar(int $idRuta, string $tipoPasajero, CarbonInterface $fecha): ?array
    {
        return static::cotizarCategorias($idRuta, $fecha)[$tipoPasajero] ?? null;
    }

    /**
     * Calcula cuánto paga cada categoría en una ruta en la fecha del viaje.
     *
     * Toma el menor entre la tarifa propia de la categoría y la tarifa base con su
     * descuento de ley. El cálculo se hace en centavos y redondea hacia arriba la mitad.
     * Las categorías sin precio en esa fecha no aparecen.
     *
     * @return array<string, array{tarifa: Tarifa, precio_base: string, porcentaje: string, precio: string, centavos: int}>
     */
    public static function cotizarCategorias(int $idRuta, CarbonInterface $fecha): array
    {
        $tarifas = static::query()
            ->where('id_ruta', $idRuta)
            ->vigentes($fecha)
            ->latest('fecha_inicio_vigencia')
            ->latest('id_tarifa')
            ->get()
            ->unique('tipo_pasajero')
            ->keyBy('tipo_pasajero');

        $reglas = ReglaDescuento::query()
            ->vigentes($fecha)
            ->latest('fecha_inicio_vigencia')
            ->latest('id_regla')
            ->get()
            ->unique('tipo_pasajero')
            ->keyBy('tipo_pasajero');

        $base = $tarifas->get(self::TIPO_BASE);
        $cotizaciones = [];

        foreach (self::TIPOS_PASAJERO as $tipo) {
            $propia = $tarifas->get($tipo);
            $cotizacion = $propia === null ? null : static::armarCotizacion($propia, self::aCentesimas($propia->precio), 0);
            $regla = $tipo === self::TIPO_BASE ? null : $reglas->get($tipo);

            if ($regla !== null && $base !== null) {
                $puntosBasicos = self::aCentesimas($regla->porcentaje);
                $conDescuento = intdiv(self::aCentesimas($base->precio) * (10000 - $puntosBasicos) + 5000, 10000);

                if ($cotizacion === null || $cotizacion['centavos'] >= $conDescuento) {
                    $cotizacion = static::armarCotizacion($base, $conDescuento, $puntosBasicos);
                }
            }

            if ($cotizacion !== null) {
                $cotizaciones[$tipo] = $cotizacion;
            }
        }

        return $cotizaciones;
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
    public static function aCentesimas(string $valor): int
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
