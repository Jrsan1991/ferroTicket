<?php

namespace App\Models;

use Database\Factories\FacturaElectronicaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Comprobante de venta que se envía al SRI. Si el SRI no responde queda en cola.
 *
 * @property int $id_factura
 * @property int $id_reserva
 * @property string $ambiente
 * @property string $establecimiento
 * @property string $punto_emision
 * @property int $secuencial
 * @property string $clave_acceso
 * @property string $tipo_identificacion
 * @property string $identificacion
 * @property string $razon_social
 * @property string|null $direccion
 * @property string|null $correo
 * @property string $total_sin_impuestos
 * @property string $total_descuento
 * @property string $porcentaje_impuesto
 * @property string $monto_impuesto
 * @property string $importe_total
 * @property string $estado
 * @property bool $simulada
 * @property int $intentos
 * @property Carbon|null $proximo_intento_en
 * @property string|null $numero_autorizacion
 * @property Carbon|null $autorizada_en
 * @property string|null $mensaje
 * @property string $xml
 * @property Carbon $fecha_emision
 * @property-read Reserva $reserva
 */
#[Table('facturas_electronicas', key: 'id_factura')]
#[Fillable([
    'id_reserva',
    'ambiente',
    'establecimiento',
    'punto_emision',
    'secuencial',
    'clave_acceso',
    'tipo_identificacion',
    'identificacion',
    'razon_social',
    'direccion',
    'correo',
    'total_sin_impuestos',
    'total_descuento',
    'porcentaje_impuesto',
    'monto_impuesto',
    'importe_total',
    'estado',
    'simulada',
    'intentos',
    'proximo_intento_en',
    'numero_autorizacion',
    'autorizada_en',
    'mensaje',
    'xml',
    'fecha_emision',
])]
#[Hidden(['xml'])]
class FacturaElectronica extends Model
{
    /** @use HasFactory<FacturaElectronicaFactory> */
    use HasFactory;

    public const PENDIENTE = 'Pendiente';

    public const AUTORIZADA = 'Autorizada';

    public const RECHAZADA = 'Rechazada';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => self::PENDIENTE,
        'simulada' => false,
        'intentos' => 0,
    ];

    /**
     * Obtiene la venta facturada.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Número visible del comprobante: establecimiento, punto de emisión y secuencial.
     */
    public function numero(): string
    {
        return sprintf('%s-%s-%09d', $this->establecimiento, $this->punto_emision, $this->secuencial);
    }

    /**
     * Filtra la cola de reintentos: pendientes cuyo próximo envío ya toca.
     *
     * @param  Builder<FacturaElectronica>  $query
     */
    #[Scope]
    protected function porEnviar(Builder $query): void
    {
        $query->where('estado', self::PENDIENTE)
            ->whereNotNull('proximo_intento_en')
            ->where('proximo_intento_en', '<=', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'secuencial' => 'integer',
            'total_sin_impuestos' => 'decimal:2',
            'total_descuento' => 'decimal:2',
            'porcentaje_impuesto' => 'decimal:2',
            'monto_impuesto' => 'decimal:2',
            'importe_total' => 'decimal:2',
            'simulada' => 'boolean',
            'intentos' => 'integer',
            'proximo_intento_en' => 'datetime',
            'autorizada_en' => 'datetime',
            'fecha_emision' => 'datetime',
        ];
    }
}
