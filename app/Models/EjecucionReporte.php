<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una corrida de un reporte programado y su resultado, destinatario por destinatario.
 *
 * @property int $id_ejecucion
 * @property int $id_programado
 * @property Carbon $programada_para
 * @property Carbon $periodo_desde
 * @property Carbon $periodo_hasta
 * @property string $estado
 * @property int $intentos
 * @property list<array{correo: string, enviado_en: string|null, id_mensaje: string|null, error: string|null}> $entregas
 * @property string|null $nombre_archivo
 * @property int|null $bytes
 * @property string|null $huella
 * @property string|null $error
 * @property Carbon|null $proximo_intento_en
 * @property Carbon|null $terminada_en
 */
#[Table('ejecuciones_reporte', key: 'id_ejecucion')]
#[Fillable([
    'id_programado',
    'programada_para',
    'periodo_desde',
    'periodo_hasta',
    'estado',
    'intentos',
    'entregas',
    'nombre_archivo',
    'bytes',
    'huella',
    'error',
    'proximo_intento_en',
    'terminada_en',
])]
class EjecucionReporte extends Model
{
    public const PENDIENTE = 'Pendiente';

    public const ENVIADO = 'Enviado';

    public const FALLIDO = 'Fallido';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => self::PENDIENTE,
        'intentos' => 0,
    ];

    /**
     * @return BelongsTo<ReporteProgramado, $this>
     */
    public function programado(): BelongsTo
    {
        return $this->belongsTo(ReporteProgramado::class, 'id_programado', 'id_programado');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'programada_para' => 'datetime',
            'periodo_desde' => 'date',
            'periodo_hasta' => 'date',
            'intentos' => 'integer',
            'entregas' => 'array',
            'bytes' => 'integer',
            'proximo_intento_en' => 'datetime',
            'terminada_en' => 'datetime',
        ];
    }
}
