<?php

namespace App\Models;

use App\Actions\Boletos\FirmaBoleto;
use Database\Factories\BoletoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * @property int $id_boleto
 * @property int $id_reserva
 * @property int $id_pasajero
 * @property int $id_tarifa
 * @property int $id_viaje
 * @property string $codigo_boleto
 * @property string $uuid
 * @property string|null $firma
 * @property string $precio
 * @property string $porcentaje_descuento
 * @property string $estado_boleto
 * @property Carbon|null $fecha_emision
 * @property-read Reserva $reserva
 * @property-read Pasajero $pasajero
 * @property-read Viaje $viaje
 */
#[Table('boletos', key: 'id_boleto')]
#[Fillable([
    'id_reserva',
    'id_pasajero',
    'id_tarifa',
    'id_viaje',
    'codigo_boleto',
    'precio',
    'porcentaje_descuento',
    'estado_boleto',
    'fecha_emision',
])]
#[Hidden(['firma'])]
class Boleto extends Model
{
    /** @use HasFactory<BoletoFactory> */
    use HasFactory;

    /**
     * Estados del boleto que todavía ocupan un asiento en el viaje.
     *
     * @var array<int, string>
     */
    public const ESTADOS_OCUPAN_ASIENTO = ['Pendiente', 'Emitido'];

    /**
     * Cambios de estado permitidos. "Usado" es el boleto ya utilizado, "Anulado" el
     * cancelado y "Reprogramado" el sustituido por otro; los tres son definitivos.
     *
     * @var array<string, list<string>>
     */
    public const TRANSICIONES = [
        'Pendiente' => ['Emitido', 'Anulado'],
        'Emitido' => ['Usado', 'Anulado', 'Reprogramado'],
        'Usado' => [],
        'Anulado' => [],
        'Reprogramado' => [],
    ];

    /**
     * Todo boleto nace con un identificador irrepetible, para el viaje de su orden, y se
     * firma al emitirse.
     */
    protected static function booted(): void
    {
        static::creating(function (Boleto $boleto): void {
            $boleto->uuid ??= (string) Str::uuid();
            $boleto->id_viaje ??= (int) Reserva::whereKey($boleto->id_reserva)->value('id_viaje');
        });

        static::created(function (Boleto $boleto): void {
            if ($boleto->estado_boleto === 'Emitido') {
                $boleto->firmar();
            }
        });

        static::updating(function (Boleto $boleto): void {
            if (! $boleto->isDirty('estado_boleto')) {
                return;
            }

            $anterior = (string) $boleto->getOriginal('estado_boleto');

            if (! in_array($boleto->estado_boleto, self::TRANSICIONES[$anterior] ?? [], true)) {
                throw new LogicException("Un boleto no puede pasar de {$anterior} a {$boleto->estado_boleto}.");
            }
        });
    }

    /**
     * Obtiene la reserva a la que pertenece el boleto.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene el viaje para el que se emitió, que cambia al reprogramarlo.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene el pasajero titular del boleto.
     *
     * @return BelongsTo<Pasajero, $this>
     */
    public function pasajero(): BelongsTo
    {
        return $this->belongsTo(Pasajero::class, 'id_pasajero', 'id_pasajero');
    }

    /**
     * Obtiene la tarifa con la que se vendió el boleto.
     *
     * @return BelongsTo<Tarifa, $this>
     */
    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(Tarifa::class, 'id_tarifa', 'id_tarifa');
    }

    /**
     * Obtiene el asiento que ocupa en el viaje.
     *
     * @return HasOne<InventarioAsiento, $this>
     */
    public function asiento(): HasOne
    {
        return $this->hasOne(InventarioAsiento::class, 'id_boleto', 'id_boleto');
    }

    /**
     * Obtiene las validaciones de abordaje realizadas sobre el boleto.
     *
     * @return HasMany<ValidacionAbordaje, $this>
     */
    public function validaciones(): HasMany
    {
        return $this->hasMany(ValidacionAbordaje::class, 'id_boleto', 'id_boleto');
    }

    /**
     * Obtiene los cambios de fecha y anulaciones registrados sobre el boleto.
     *
     * @return HasMany<CambioBoleto, $this>
     */
    public function cambios(): HasMany
    {
        return $this->hasMany(CambioBoleto::class, 'id_boleto', 'id_boleto')->orderBy('id_cambio');
    }

    /**
     * Genera un nuevo código único de boleto, utilizado como contenido del código QR.
     */
    public static function generarCodigo(): string
    {
        return 'BOL-'.Str::upper((string) Str::ulid());
    }

    /**
     * Firma el contenido de su código QR.
     */
    public function firmar(): void
    {
        $this->forceFill([
            'firma' => FirmaBoleto::firmar($this->uuid, $this->id_viaje, $this->id_pasajero),
        ])->saveQuietly();
    }

    /**
     * Si el boleto sirve ahora mismo y, cuando no, por qué.
     *
     * @return array{estado: string, vigente: bool, mensaje: string}
     */
    public function vigencia(): array
    {
        $viaje = $this->viaje;
        $zona = config('ferrocarril.zona_horaria');

        [$estado, $mensaje] = match (true) {
            $this->estado_boleto === 'Pendiente' => ['PendienteDePago', 'Falta el pago: todavía no sirve para abordar.'],
            $this->estado_boleto === 'Usado' => ['Usado', 'Ya se usó para abordar.'],
            $this->estado_boleto === 'Anulado' => ['Anulado', 'Fue anulado.'],
            $this->estado_boleto === 'Reprogramado' => ['Reprogramado', 'Fue reemplazado por otro boleto.'],
            $viaje->estado_viaje === 'Cancelado' => ['ViajeCancelado', 'El viaje fue cancelado.'],
            $viaje->estado_viaje === 'Suspendido' => ['ViajeSuspendido', 'El viaje está suspendido.'],
            $viaje->fecha_hora_salida->setTimezone($zona)->toDateString() < now($zona)->toDateString() => ['Vencido', 'La fecha del viaje ya pasó.'],
            default => ['Vigente', 'Válido para abordar el día del viaje.'],
        };

        return ['estado' => $estado, 'vigente' => $estado === 'Vigente', 'mensaje' => $mensaje];
    }

    /**
     * Determina si el boleto puede utilizarse para abordar.
     */
    public function estaVigente(): bool
    {
        return $this->estado_boleto === 'Emitido';
    }

    /**
     * Marca el boleto como usado tras un abordaje exitoso.
     */
    public function marcarUsado(): bool
    {
        return $this->update(['estado_boleto' => 'Usado']);
    }

    /**
     * Determina si el boleto todavía puede anularse.
     */
    public function puedeAnularse(): bool
    {
        return in_array($this->estado_boleto, self::ESTADOS_OCUPAN_ASIENTO, true);
    }

    /**
     * Anula el boleto y libera su asiento en el viaje.
     */
    public function anular(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_boleto' => 'Anulado']);

            Viaje::whereKey($this->id_viaje)->lockForUpdate()->firstOrFail()->liberarAsientos([$this->id_boleto]);
        });
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_viaje' => 'integer',
            'precio' => 'decimal:2',
            'porcentaje_descuento' => 'decimal:2',
            'fecha_emision' => 'datetime',
        ];
    }
}
