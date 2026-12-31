<?php

namespace App\Models;

use Database\Factories\VentaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una reserva pagada: de qué canal vino, quién la cobró y cuándo.
 *
 * @property int $id_venta
 * @property int $id_reserva
 * @property string $canal
 * @property int|null $id_operador
 * @property string|null $caja
 * @property string|null $metodo_pago
 * @property string $monto
 * @property string $estado
 * @property Carbon $fecha_venta
 * @property-read Reserva $reserva
 * @property-read Usuario|null $operador
 */
#[Table('ventas', key: 'id_venta')]
#[Fillable(['id_reserva', 'canal', 'id_operador', 'caja', 'metodo_pago', 'monto', 'estado', 'fecha_venta'])]
class Venta extends Model
{
    /** @use HasFactory<VentaFactory> */
    use HasFactory;

    /**
     * Canales por los que puede llegar una venta.
     *
     * @var list<string>
     */
    public const CANALES = ['Web', 'Agencia', 'Taquilla'];

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'Registrada',
    ];

    /**
     * Obtiene la reserva vendida.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene el miembro del personal que cobró la venta.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function operador(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_operador', 'id_usuario');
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
            'fecha_venta' => 'datetime',
        ];
    }
}
