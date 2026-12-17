<?php

namespace App\Models;

use Database\Factories\PagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
     * Get the reservation being paid.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Get the staff member who registered the payment.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * Determine if the payment is still awaiting a decision.
     */
    public function estaPendiente(): bool
    {
        return $this->estado_pago === 'Pendiente';
    }

    /**
     * Approve the payment and confirm the reservation once it is fully paid.
     */
    public function aprobar(): void
    {
        DB::transaction(function (): void {
            $this->update(['estado_pago' => 'Aprobado', 'fecha_pago' => now()]);

            $reserva = $this->reserva;

            if ($reserva->estaPendiente() && $reserva->saldoPendiente() <= 0) {
                $reserva->confirmar();
            }
        });
    }

    /**
     * Reject the payment.
     */
    public function rechazar(): bool
    {
        return $this->update(['estado_pago' => 'Rechazado']);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'fecha_pago' => 'datetime',
        ];
    }
}
