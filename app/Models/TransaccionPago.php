<?php

namespace App\Models;

use Database\Factories\TransaccionPagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Un intento de cobro en la pasarela. No contiene ningún dato de la tarjeta.
 *
 * @property int $id_transaccion
 * @property int $id_reserva
 * @property int|null $id_pago
 * @property string $pasarela
 * @property string $referencia
 * @property string|null $token_autorizacion
 * @property string $monto
 * @property string $estado
 * @property string|null $mensaje
 * @property Carbon $expira_en
 * @property Carbon|null $resuelta_en
 * @property Carbon|null $created_at
 * @property-read Reserva $reserva
 */
#[Table('transacciones_pago', key: 'id_transaccion')]
#[Fillable([
    'id_reserva',
    'id_pago',
    'pasarela',
    'referencia',
    'token_autorizacion',
    'monto',
    'estado',
    'mensaje',
    'expira_en',
    'resuelta_en',
])]
class TransaccionPago extends Model
{
    /** @use HasFactory<TransaccionPagoFactory> */
    use HasFactory;

    public const INICIADA = 'Iniciada';

    public const APROBADA = 'Aprobada';

    public const RECHAZADA = 'Rechazada';

    public const ABANDONADA = 'Abandonada';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => self::INICIADA,
    ];

    /**
     * Obtiene la reserva que se está cobrando.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene el pago que generó al aprobarse.
     *
     * @return BelongsTo<Pago, $this>
     */
    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    /**
     * Genera la referencia propia con la que se identifica el cobro en la pasarela.
     */
    public static function generarReferencia(): string
    {
        return 'TRX-'.Str::upper((string) Str::ulid());
    }

    /**
     * Filtra los cobros que todavía pueden completarse.
     *
     * @param  Builder<TransaccionPago>  $query
     */
    #[Scope]
    protected function enCurso(Builder $query): void
    {
        $query->where('estado', self::INICIADA)->where('expira_en', '>', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'expira_en' => 'datetime',
            'resuelta_en' => 'datetime',
        ];
    }
}
