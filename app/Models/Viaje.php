<?php

namespace App\Models;

use App\Concerns\GestionaInventario;
use Carbon\CarbonInterface;
use Database\Factories\ViajeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id_viaje
 * @property int $id_ruta
 * @property int|null $id_frecuencia
 * @property string $convoy
 * @property Carbon $fecha_hora_salida
 * @property Carbon|null $fecha_hora_llegada
 * @property int $capacidad_total
 * @property int $asientos_disponibles
 * @property string $precio_base
 * @property string $estado_viaje
 */
#[Table('viajes', key: 'id_viaje')]
#[Fillable([
    'id_ruta',
    'id_frecuencia',
    'convoy',
    'fecha_hora_salida',
    'fecha_hora_llegada',
    'capacidad_total',
    'asientos_disponibles',
    'precio_base',
    'estado_viaje',
])]
class Viaje extends Model
{
    /** @use HasFactory<ViajeFactory> */
    use GestionaInventario, HasFactory;

    /**
     * Estados posibles de un viaje.
     *
     * @var list<string>
     */
    public const ESTADOS = ['Programado', 'En curso', 'Finalizado', 'Cancelado', 'Suspendido'];

    /**
     * Estados en los que el viaje no ocupa su convoy y por tanto no genera solapamientos.
     *
     * @var list<string>
     */
    public const ESTADOS_SIN_CONVOY = ['Cancelado', 'Suspendido'];

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado_viaje' => 'Programado',
    ];

    /**
     * Completa los datos de un viaje nuevo y genera su inventario de asientos.
     */
    protected static function booted(): void
    {
        static::creating(function (Viaje $viaje): void {
            $viaje->convoy ??= config('ferrocarril.convoy');
            $viaje->asignarLlegadaPredeterminada();
        });

        static::created(fn (Viaje $viaje) => $viaje->generarInventario());
    }

    /**
     * Mayor capacidad que puede repartirse en los vagones predeterminados.
     */
    public static function capacidadMaxima(): int
    {
        return (int) config('ferrocarril.max_vagones') * (int) config('ferrocarril.asientos_por_vagon');
    }

    /**
     * Obtiene la frecuencia que generó este viaje, si es recurrente.
     *
     * @return BelongsTo<Frecuencia, $this>
     */
    public function frecuencia(): BelongsTo
    {
        return $this->belongsTo(Frecuencia::class, 'id_frecuencia', 'id_frecuencia');
    }

    /**
     * Obtiene la ruta ferroviaria a la que pertenece este viaje.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene las reservas realizadas para este viaje.
     *
     * @return HasMany<Reserva, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Los boletos emitidos para este viaje, incluidos los que llegaron por cambio de fecha.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene las incidencias operativas reportadas en este viaje.
     *
     * @return HasMany<IncidenciaOperativa, $this>
     */
    public function incidencias(): HasMany
    {
        return $this->hasMany(IncidenciaOperativa::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Añade "cupos_libres": los asientos libres que además nadie tiene retenidos en este momento.
     *
     * Es una sola consulta de lectura, sin bloqueos, apoyada en los índices del inventario.
     *
     * @param  Builder<Viaje>  $query
     */
    #[Scope]
    protected function conCuposLibres(Builder $query): void
    {
        $query->withCount(['asientos as cupos_libres' => fn (Builder $asientos) => $asientos
            ->where('estado', InventarioAsiento::LIBRE)
            ->whereNotIn('id_asiento', ReservaTemporal::query()->vigentes()->select('id_asiento'))]);
    }

    /**
     * Filtra los viajes en curso y los programados o suspendidos que aún no han salido.
     *
     * @param  Builder<Viaje>  $query
     */
    #[Scope]
    protected function activos(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('estado_viaje', 'En curso')
            ->orWhere(fn (Builder $query) => $query
                ->whereIn('estado_viaje', ['Programado', 'Suspendido'])
                ->where('fecha_hora_salida', '>', now())));
    }

    /**
     * Filtra los viajes del convoy cuyo horario se cruza con el intervalo indicado.
     *
     * Los viajes cancelados o suspendidos no ocupan el convoy.
     *
     * @param  Builder<Viaje>  $query
     */
    #[Scope]
    protected function solapadosCon(Builder $query, string $convoy, CarbonInterface $inicio, CarbonInterface $fin): void
    {
        $query->where('convoy', $convoy)
            ->whereNotIn('estado_viaje', self::ESTADOS_SIN_CONVOY)
            ->where('fecha_hora_salida', '<', $fin)
            ->where('fecha_hora_llegada', '>', $inicio);
    }

    /**
     * Normaliza el nombre de un convoy y reutiliza la escritura de uno ya registrado.
     */
    public static function nombreConvoy(?string $nombre): string
    {
        $limpio = Str::squish((string) $nombre) ?: config('ferrocarril.convoy');
        $buscado = mb_strtolower($limpio);

        return static::query()->distinct()->pluck('convoy')
            ->first(fn (string $registrado): bool => mb_strtolower($registrado) === $buscado) ?? $limpio;
    }

    /**
     * Estima la llegada cuando no se indicó.
     */
    public function asignarLlegadaPredeterminada(): void
    {
        $this->fecha_hora_llegada ??= $this->fecha_hora_salida->copy()->addMinutes(config('ferrocarril.duracion_minutos'));
    }

    /**
     * Describe el horario del viaje en la hora local del ferrocarril.
     */
    public function horarioLocal(): string
    {
        $zona = config('ferrocarril.zona_horaria');
        $salida = $this->fecha_hora_salida->copy()->setTimezone($zona)->format('d/m/Y H:i');
        $llegada = $this->fecha_hora_llegada?->copy()->setTimezone($zona)->format('d/m/Y H:i');

        return "del {$salida} al {$llegada}";
    }

    /**
     * Determina si el viaje es oficial y vigente, es decir, si admite nuevas reservas.
     */
    public function aceptaReservas(): bool
    {
        return $this->estado_viaje === 'Programado'
            && $this->fecha_hora_salida->isFuture()
            && $this->ruta->estado_ruta === 'Activa';
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_hora_salida' => 'datetime',
            'fecha_hora_llegada' => 'datetime',
            'capacidad_total' => 'integer',
            'asientos_disponibles' => 'integer',
            'precio_base' => 'decimal:2',
        ];
    }
}
