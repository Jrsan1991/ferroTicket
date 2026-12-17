<?php

namespace App\Models;

use Database\Factories\BoletoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
    'estado_boleto',
    'fecha_emision',
])]
class Boleto extends Model
{
    /** @use HasFactory<BoletoFactory> */
    use HasFactory;

    /**
     * The ticket states that still hold a seat on the trip.
     *
     * @var array<int, string>
     */
    public const ESTADOS_OCUPAN_ASIENTO = ['Pendiente', 'Emitido'];

    /**
     * Get the reservation the ticket belongs to.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Get the passenger holding the ticket.
     *
     * @return BelongsTo<Pasajero, $this>
     */
    public function pasajero(): BelongsTo
    {
        return $this->belongsTo(Pasajero::class, 'id_pasajero', 'id_pasajero');
    }

    /**
     * Get the fare the ticket was sold with.
     *
     * @return BelongsTo<Tarifa, $this>
     */
    public function tarifa(): BelongsTo
    {
        return $this->belongsTo(Tarifa::class, 'id_tarifa', 'id_tarifa');
    }

    /**
     * Get the boarding validations performed on the ticket.
     *
     * @return HasMany<ValidacionAbordaje, $this>
     */
    public function validaciones(): HasMany
    {
        return $this->hasMany(ValidacionAbordaje::class, 'id_boleto', 'id_boleto');
    }

    /**
     * Generate a new unique ticket code, used as the QR content.
     */
    public static function generarCodigo(): string
    {
        return 'BOL-'.Str::upper((string) Str::ulid());
    }

    /**
     * Determine if the ticket can be used to board.
     */
    public function estaVigente(): bool
    {
        return $this->estado_boleto === 'Emitido';
    }

    /**
     * Mark the ticket as used after a successful boarding.
     */
    public function marcarUsado(): bool
    {
        return $this->update(['estado_boleto' => 'Usado']);
    }

    /**
     * Determine if the ticket can still be voided.
     */
    public function puedeAnularse(): bool
    {
        return in_array($this->estado_boleto, self::ESTADOS_OCUPAN_ASIENTO, true);
    }

    /**
     * Void the ticket and release its seat on the trip.
     */
    public function anular(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_boleto' => 'Anulado']);

            Viaje::whereKey($this->reserva->id_viaje)->increment('asientos_disponibles');
        });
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
            'fecha_emision' => 'datetime',
        ];
    }
}
