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
     * Minutos durante los cuales una reserva pendiente retiene sus asientos antes de expirar.
     */
    public const MINUTOS_EXPIRACION = 30;

    /**
     * Obtiene el usuario que realizó la reserva.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene el viaje reservado.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene los pasajeros que viajan con esta reserva.
     *
     * @return HasMany<Pasajero, $this>
     */
    public function pasajeros(): HasMany
    {
        return $this->hasMany(Pasajero::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene los boletos de esta reserva.
     *
     * @return HasMany<Boleto, $this>
     */
    public function boletos(): HasMany
    {
        return $this->hasMany(Boleto::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene los pagos registrados para esta reserva.
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Genera un nuevo código único de reserva.
     */
    public static function generarCodigo(): string
    {
        do {
            $codigo = 'RES-'.Str::upper(Str::random(10));
        } while (static::where('codigo_reserva', $codigo)->exists());

        return $codigo;
    }

    /**
     * Determina si la reserva todavía está pendiente de pago.
     */
    public function estaPendiente(): bool
    {
        return $this->estado_reserva === 'Pendiente';
    }

    /**
     * Determina si la reserva pendiente ya superó su tiempo de expiración.
     */
    public function haExpirado(): bool
    {
        return $this->fecha_expiracion !== null && $this->fecha_expiracion->isPast();
    }

    /**
     * Obtiene el monto total ya pagado mediante pagos aprobados.
     */
    public function montoPagado(): float
    {
        return (float) $this->pagos()->where('estado_pago', 'Aprobado')->sum('monto');
    }

    /**
     * Obtiene el monto pendiente por pagar de la reserva.
     */
    public function saldoPendiente(): float
    {
        return round(max((float) $this->monto_total - $this->montoPagado(), 0), 2);
    }

    /**
     * Confirma la reserva, emite sus boletos y notifica al usuario.
     */
    public function confirmar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_reserva' => 'Confirmada', 'fecha_expiracion' => null]);

            $emitidos = $this->boletos()->where('estado_boleto', 'Pendiente')->pluck('id_boleto')->all();

            $this->boletos()->whereKey($emitidos)->update([
                'estado_boleto' => 'Emitido',
                'fecha_emision' => now(),
            ]);

            $this->viaje->venderAsientos($emitidos);

            Notificacion::enviar(
                $this->usuario,
                'Reserva confirmada',
                "Tu reserva {$this->codigo_reserva} fue confirmada y tus boletos ya fueron emitidos.",
                'Reserva',
            );
        });
    }

    /**
     * Cancela la reserva, anula sus boletos sin usar y libera sus asientos.
     */
    public function cancelar(): void
    {
        DB::transaction(function (): void {
            $anulados = $this->boletos()
                ->whereIn('estado_boleto', Boleto::ESTADOS_OCUPAN_ASIENTO)
                ->pluck('id_boleto')
                ->all();

            if ($anulados !== []) {
                $this->boletos()->whereKey($anulados)->update(['estado_boleto' => 'Anulado']);
                Viaje::whereKey($this->id_viaje)->lockForUpdate()->firstOrFail()->liberarAsientos($anulados);
            }

            $this->update(['estado_reserva' => 'Cancelada', 'fecha_expiracion' => null]);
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
            'cantidad_pasajeros' => 'integer',
            'monto_total' => 'decimal:2',
            'fecha_expiracion' => 'datetime',
        ];
    }
}
