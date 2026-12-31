<?php

namespace App\Models;

use Database\Factories\PagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id_pago
 * @property int $id_reserva
 * @property int|null $id_usuario
 * @property string $monto
 * @property string $metodo_pago
 * @property string|null $referencia_transaccion
 * @property string $estado_pago
 * @property Carbon|null $fecha_pago
 * @property-read Reserva $reserva
 */
#[Table('pagos', key: 'id_pago')]
#[Fillable([
    'id_reserva',
    'id_usuario',
    'monto',
    'metodo_pago',
    'referencia_transaccion',
    'estado_pago',
    'fecha_pago',
])]
class Pago extends Model
{
    /** @use HasFactory<PagoFactory> */
    use HasFactory;

    /**
     * Estados de un pago que todavía representa dinero: recibido o por verificar.
     *
     * @var list<string>
     */
    public const ESTADOS_QUE_CUENTAN = ['Pendiente', 'Aprobado'];

    /**
     * Obtiene la reserva que se está pagando.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene el miembro del personal que registró el pago.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Obtiene el cobro en línea que lo originó, si se pagó por la pasarela.
     *
     * @return HasOne<TransaccionPago, $this>
     */
    public function transaccion(): HasOne
    {
        return $this->hasOne(TransaccionPago::class, 'id_pago', 'id_pago');
    }

    /**
     * Determina si el pago todavía está pendiente de resolución.
     */
    public function estaPendiente(): bool
    {
        return $this->estado_pago === 'Pendiente';
    }

    /**
     * Aprueba el pago y confirma la reserva una vez que esté pagada en su totalidad.
     */
    public function aprobar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_pago' => 'Aprobado', 'fecha_pago' => now()]);

            $reserva = $this->reserva;

            if (! $reserva->estaPendiente()) {
                return;
            }

            if ($reserva->saldoPendiente() <= 0) {
                $reserva->confirmar();

                return;
            }

            // Con dinero recibido la reserva ya no vence: el saldo se completa después.
            $reserva->update(['fecha_expiracion' => null]);
        });
    }

    /**
     * Rechaza el pago.
     */
    public function rechazar(): bool
    {
        return $this->update(['estado_pago' => 'Rechazado']);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'fecha_pago' => 'datetime',
            'id_reserva' => 'integer',
            'id_usuario' => 'integer',
            'estado_pago' => 'string',
        ];
    }
}
