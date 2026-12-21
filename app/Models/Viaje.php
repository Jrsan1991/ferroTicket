<?php

namespace App\Models;

use Database\Factories\ViajeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
     * Obtiene la ruta ferroviaria a la que pertenece este viaje.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene las reservas realizadas para este viaje.
     *
     * @return HasMany<Reserva, $this>
     */
    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene las incidencias operativas reportadas en este viaje.
     *
     * @return HasMany<IncidenciaOperativa, $this>
     */
    public function incidencias(): HasMany
    {
        return $this->hasMany(IncidenciaOperativa::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Determina si el viaje todavía acepta nuevas reservas.
     */
    public function aceptaReservas(): bool
    {
        return $this->estado_viaje === 'Programado' && $this->fecha_hora_salida->isFuture();
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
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
