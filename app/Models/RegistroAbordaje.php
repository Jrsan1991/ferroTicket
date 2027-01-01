<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * El embarque efectivo de un boleto. Hay como mucho uno por boleto.
 *
 * @property int $id_registro
 * @property int $id_boleto
 * @property int $id_viaje
 * @property int|null $id_usuario
 * @property string $estacion
 * @property Carbon $fecha_hora_abordaje
 * @property string $origen
 * @property string|null $id_dispositivo
 * @property Carbon|null $sincronizado_en
 */
#[Table('registros_abordaje', key: 'id_registro')]
#[WithoutTimestamps]
#[Fillable([
    'id_boleto',
    'id_viaje',
    'id_usuario',
    'estacion',
    'fecha_hora_abordaje',
    'origen',
    'id_dispositivo',
    'sincronizado_en',
])]
class RegistroAbordaje extends Model
{
    public const EN_LINEA = 'En linea';

    public const SIN_CONEXION = 'Sin conexion';

    /**
     * @return BelongsTo<Boleto, $this>
     */
    public function boleto(): BelongsTo
    {
        return $this->belongsTo(Boleto::class, 'id_boleto', 'id_boleto');
    }

    /**
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * El personal de control que lo embarcó.
     *
     * @return BelongsTo<Usuario, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_usuario', 'id_usuario');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_hora_abordaje' => 'datetime',
            'sincronizado_en' => 'datetime',
        ];
    }
}
