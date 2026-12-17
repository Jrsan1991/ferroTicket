<?php

namespace App\Models;

use Database\Factories\ViajeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id_viaje
 * @property int $id_ruta
 * @property Carbon $fecha_hora_salida
 * @property Carbon|null $fecha_hora_llegada
 * @property int $capacidad_total
 * @property int $asientos_disponibles
 * @property string $precio_base
 * @property string $estado_viaje
 */
#[Table('viajes', key: 'id_viaje')]
#[Fillable([
    'id_ruta',
    'fecha_hora_salida',
    'fecha_hora_llegada',
    'capacidad_total',
    'asientos_disponibles',
    'precio_base',
    'estado_viaje',
])]
class Viaje extends Model
{
    /** @use HasFactory<ViajeFactory> */
    use HasFactory;

    /**
     * Get the railway route this trip belongs to.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_hora_salida' => 'datetime',
            'fecha_hora_llegada' => 'datetime',
            'capacidad_total' => 'integer',
            'asientos_disponibles' => 'integer',
            'precio_base' => 'decimal:2',
        ];
    }
}
