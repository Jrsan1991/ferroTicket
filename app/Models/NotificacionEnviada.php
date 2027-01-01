<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un correo despachado a un pasajero y su acuse.
 *
 * @property int $id_envio
 * @property string $tipo
 * @property string $canal
 * @property string $destinatario
 * @property string $asunto
 * @property int|null $id_reserva
 * @property int|null $id_boleto
 * @property int|null $id_incidencia
 * @property array<string, mixed>|null $datos
 * @property string $estado
 * @property int $intentos
 * @property string|null $ultimo_error
 * @property string|null $id_mensaje
 * @property Carbon|null $enviado_en
 * @property Carbon|null $proximo_intento_en
 */
#[Table('notificaciones_enviadas', key: 'id_envio')]
#[Fillable([
    'tipo',
    'canal',
    'destinatario',
    'asunto',
    'id_reserva',
    'id_boleto',
    'id_incidencia',
    'datos',
    'estado',
    'intentos',
    'ultimo_error',
    'id_mensaje',
    'enviado_en',
    'proximo_intento_en',
])]
class NotificacionEnviada extends Model
{
    public const PENDIENTE = 'Pendiente';

    public const ENVIADO = 'Enviado';

    public const FALLIDO = 'Fallido';

    public const TIPOS = ['Boleto', 'Factura', 'Cambio', 'Alerta'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'canal' => 'Email',
        'estado' => self::PENDIENTE,
        'intentos' => 0,
    ];

    /**
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * @return BelongsTo<Boleto, $this>
     */
    public function boleto(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto', 'id_boleto');
    }

    /**
     * @return BelongsTo<IncidenciaOperativa, $this>
     */
    public function incidencia(): BelongsTo
    {
        return $this->belongsTo(IncidenciaOperativa::class, 'id_incidencia', 'id_incidencia');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'datos' => 'array',
            'intentos' => 'integer',
            'enviado_en' => 'datetime',
            'proximo_intento_en' => 'datetime',
        ];
    }
}
