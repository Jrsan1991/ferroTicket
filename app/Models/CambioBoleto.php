<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una reprogramación o anulación: el estado anterior y el nuevo, el QR que quedó sin
 * validez, el que lo reemplazó, quién lo hizo y por qué.
 *
 * @property int $id_cambio
 * @property int $id_boleto
 * @property int|null $id_boleto_nuevo
 * @property string $tipo
 * @property string $motivo
 * @property Carbon $fecha_cambio
 */
#[Table('historial_cambios_boleto', key: 'id_cambio')]
#[WithoutTimestamps]
#[Fillable([
    'id_boleto',
    'id_boleto_nuevo',
    'tipo',
    'motivo',
    'estado_anterior',
    'estado_nuevo',
    'codigo_anterior',
    'codigo_nuevo',
    'id_viaje_anterior',
    'id_viaje_nuevo',
    'asiento_anterior',
    'asiento_nuevo',
    'id_usuario',
    'fecha_cambio',
])]
class CambioBoleto extends Model
{
    public const REPROGRAMACION = 'Reprogramacion';

    public const ANULACION = 'Anulacion';

    /**
     * Anota que un boleto dejó de valer, y por cuál se reemplazó si hubo reemplazo.
     *
     * @param  Boleto  $anterior  Todavía con el estado y el asiento que tenía.
     */
    public static function registrar(
        Boleto $anterior,
        string $tipo,
        string $motivo,
        ?int $idUsuario,
        ?Boleto $nuevo = null,
    ): self {
        return self::create([
            'id_boleto' => $anterior->id_boleto,
            'id_boleto_nuevo' => $nuevo?->id_boleto,
            'tipo' => $tipo,
            'motivo' => mb_substr($motivo, 0, 255),
            'estado_anterior' => $anterior->estado_boleto,
            'estado_nuevo' => $tipo === self::ANULACION ? 'Anulado' : 'Reprogramado',
            'codigo_anterior' => $anterior->codigo_boleto,
            'codigo_nuevo' => $nuevo?->codigo_boleto,
            'id_viaje_anterior' => $anterior->id_viaje,
            'id_viaje_nuevo' => $nuevo?->id_viaje,
            'asiento_anterior' => self::describirAsiento($anterior),
            'asiento_nuevo' => $nuevo === null ? null : self::describirAsiento($nuevo),
            'id_usuario' => $idUsuario,
            'fecha_cambio' => now(),
        ]);
    }

    /**
     * @return BelongsTo<Boleto, $this>
     */
    public function boleto(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto', 'id_boleto');
    }

    /**
     * @return BelongsTo<Boleto, $this>
     */
    public function boletoNuevo(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto_nuevo', 'id_boleto');
    }

    /**
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * @return BelongsTo<Viaje, $this>
     */
    public function viajeAnterior(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje_anterior', 'id_viaje');
    }

    /**
     * @return BelongsTo<Viaje, $this>
     */
    public function viajeNuevo(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje_nuevo', 'id_viaje');
    }

    protected static function describirAsiento(Boleto $boleto): ?string
    {
        $asiento = $boleto->asiento()->with('vagon')->first();

        return $asiento === null ? null : "Vagón {$asiento->vagon->numero}, asiento {$asiento->numero}";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fecha_cambio' => 'datetime'];
    }
}
