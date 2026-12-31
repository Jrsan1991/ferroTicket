<?php

namespace App\Models;

use Database\Factories\BoletoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id_boleto
 * @property int $id_reserva
 * @property int $id_pasajero
 * @property int $id_tarifa
 * @property string $codigo_boleto
 * @property string $precio
 * @property string $porcentaje_descuento
 * @property string $estado_boleto
 * @property Carbon|null $fecha_emision
 * @property-read Reserva $reserva
 * @property-read Pasajero $pasajero
 */
#[Table('boletos', key: 'id_boleto')]
#[Fillable([
    'id_reserva',
    'id_pasajero',
    'id_tarifa',
    'codigo_boleto',
    'precio',
    'porcentaje_descuento',
    'estado_boleto',
    'fecha_emision',
])]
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
     * Obtiene la reserva a la que pertenece el boleto.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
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
     * Genera un nuevo código único de boleto, utilizado como contenido del código QR.
     */
    public static function generarCodigo(): string
    {
        return 'BOL-'.Str::upper((string) Str::ulid());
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

            Viaje::whereKey($this->reserva->id_viaje)->lockForUpdate()->firstOrFail()->liberarAsientos([$this->id_boleto]);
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
            'precio' => 'decimal:2',
            'porcentaje_descuento' => 'decimal:2',
            'fecha_emision' => 'datetime',
        ];
    }
}
