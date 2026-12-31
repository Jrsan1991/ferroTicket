<?php

namespace App\Models;

use Database\Factories\ReembolsoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Devolución de dinero de una venta. Nace pendiente y la autoriza el personal financiero.
 *
 * @property int $id_reembolso
 * @property int $id_reserva
 * @property int|null $id_transaccion
 * @property string $monto
 * @property string $motivo
 * @property string $estado
 * @property string|null $referencia
 * @property string|null $observacion
 * @property int|null $solicitado_por
 * @property int|null $resuelto_por
 * @property Carbon|null $resuelto_en
 * @property Carbon|null $created_at
 * @property-read Reserva $reserva
 * @property-read TransaccionPago|null $transaccion
 */
#[Table('reembolsos', key: 'id_reembolso')]
#[Fillable([
    'id_reserva',
    'id_transaccion',
    'monto',
    'motivo',
    'estado',
    'referencia',
    'observacion',
    'solicitado_por',
    'resuelto_por',
    'resuelto_en',
])]
class Reembolso extends Model
{
    /** @use HasFactory<ReembolsoFactory> */
    use HasFactory;

    public const PENDIENTE = 'Pendiente';

    public const PROCESADO = 'Procesado';

    public const RECHAZADO = 'Rechazado';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => self::PENDIENTE,
    ];

    /**
     * Pide devolver dinero de una orden sin superar lo cobrado y todavía no comprometido.
     *
     * Cada cobro de la pasarela se devuelve por separado, el más reciente primero, porque
     * solo admite reversar lo que cobró. Lo recibido en caja queda en otra devolución.
     *
     * @param  float|null  $monto  Si se omite, se pide devolver todo lo que queda.
     * @return list<self>
     */
    public static function solicitar(Reserva $reserva, string $motivo, ?float $monto = null, ?int $idUsuario = null): array
    {
        $disponible = $reserva->montoReembolsable();
        $restante = (int) round(min($monto ?? $disponible, $disponible) * 100);
        $creadas = [];

        $cobros = $reserva->transacciones()
            ->with('pago')
            ->where('estado', TransaccionPago::APROBADA)
            ->latest('id_transaccion')
            ->get();

        $origenes = [];

        foreach ($cobros as $cobro) {
            $devuelto = (float) static::where('id_transaccion', $cobro->id_transaccion)
                ->where('estado', '!=', self::RECHAZADO)
                ->sum('monto');

            $origenes[] = [
                $cobro->id_transaccion,
                max(0, (int) round(((float) ($cobro->pago->monto ?? $cobro->monto) - $devuelto) * 100)),
            ];
        }

        $origenes[] = [null, $restante];

        foreach ($origenes as [$idTransaccion, $tope]) {
            $parte = min($restante, $tope);

            if ($parte <= 0) {
                continue;
            }

            $creadas[] = static::create([
                'id_reserva' => $reserva->id_reserva,
                'id_transaccion' => $idTransaccion,
                'monto' => $parte / 100,
                'motivo' => mb_substr($motivo, 0, 200),
                'solicitado_por' => $idUsuario,
            ]);
            $restante -= $parte;
        }

        return $creadas;
    }

    /**
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * @return BelongsTo<TransaccionPago, $this>
     */
    public function transaccion(): BelongsTo
    {
        return $this->belongsTo(TransaccionPago::class, 'id_transaccion', 'id_transaccion');
    }

    /**
     * Quien autorizó o rechazó la devolución.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function resolutor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'resuelto_por', 'id_usuario');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'resuelto_en' => 'datetime',
        ];
    }
}
