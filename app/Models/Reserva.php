<?php

namespace App\Models;

use Database\Factories\ReservaFactory;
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
 * @property int $id_reserva
 * @property int $id_usuario
 * @property int $id_viaje
 * @property string $codigo_reserva
 * @property int $cantidad_pasajeros
 * @property string $monto_total
 * @property string $estado_reserva
 * @property Carbon|null $fecha_expiracion
 * @property-read Usuario $usuario
 * @property-read Viaje $viaje
 */
#[Table('reservas', key: 'id_reserva')]
#[Fillable([
    'id_usuario',
    'id_viaje',
    'codigo_reserva',
    'cantidad_pasajeros',
    'monto_total',
    'estado_reserva',
    'fecha_expiracion',
])]
class Reserva extends Model
{
    /** @use HasFactory<ReservaFactory> */
    use HasFactory;

    /**
     * Minutes a pending reservation holds its seats before expiring.
     */
    public const MINUTOS_EXPIRACION = 30;

    /**
     * Get the user who made the reservation.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Get the reserved trip.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Get the passengers travelling on this reservation.
     *
     * @return HasMany<Pasajero, $this>
     */
    public function pasajeros(): HasMany
    {
        return $this->hasMany(Pasajero::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Get the tickets of this reservation.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Get the payments registered for this reservation.
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Generate a new unique reservation code.
     */
    public static function generarCodigo(): string
    {
        do {
            $codigo = 'RES-'.Str::upper(Str::random(10));
        } while (static::where('codigo_reserva', $codigo)->exists());

        return $codigo;
    }

    /**
     * Determine if the reservation is still awaiting payment.
     */
    public function estaPendiente(): bool
    {
        return $this->estado_reserva === 'Pendiente';
    }

    /**
     * Determine if the pending reservation has passed its expiration time.
     */
    public function haExpirado(): bool
    {
        return $this->fecha_expiracion !== null && $this->fecha_expiracion->isPast();
    }

    /**
     * Get the total amount already paid through approved payments.
     */
    public function montoPagado(): float
    {
        return (float) $this->pagos()->where('estado_pago', 'Aprobado')->sum('monto');
    }

    /**
     * Get the amount still owed on the reservation.
     */
    public function saldoPendiente(): float
    {
        return round(max((float) $this->monto_total - $this->montoPagado(), 0), 2);
    }

    /**
     * Confirm the reservation, issue its tickets and notify the user.
     */
    public function confirmar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_reserva' => 'Confirmada', 'fecha_expiracion' => null]);

            $this->boletos()->where('estado_boleto', 'Pendiente')->update([
                'estado_boleto' => 'Emitido',
                'fecha_emision' => now(),
            ]);

            Notificacion::enviar(
                $this->usuario,
                'Reserva confirmada',
                "Tu reserva {$this->codigo_reserva} fue confirmada y tus boletos ya fueron emitidos.",
                'Reserva',
            );
        });
    }

    /**
     * Cancel the reservation, void its unused tickets and release their seats.
     */
    public function cancelar(): void
    {
        DB::transaction(function (): void {
            $liberados = $this->boletos()
                ->whereIn('estado_boleto', Boleto::ESTADOS_OCUPAN_ASIENTO)
                ->update(['estado_boleto' => 'Anulado']);

            if ($liberados > 0) {
                Viaje::whereKey($this->id_viaje)->increment('asientos_disponibles', $liberados);
            }

            $this->update(['estado_reserva' => 'Cancelada', 'fecha_expiracion' => null]);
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
            'cantidad_pasajeros' => 'integer',
            'monto_total' => 'decimal:2',
            'fecha_expiracion' => 'datetime',
        ];
    }
}
