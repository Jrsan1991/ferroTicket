<?php

namespace App\Models;

use Database\Factories\PasajeroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id_pasajero
 * @property int $id_reserva
 * @property string $nombre
 * @property string $apellido
 * @property string $identificacion
 * @property Carbon|null $fecha_nacimiento
 * @property string $tipo_pasajero
 * @property-read Reserva $reserva
 */
#[Table('pasajeros', key: 'id_pasajero')]
#[Fillable([
    'id_reserva',
    'nombre',
    'apellido',
    'identificacion',
    'fecha_nacimiento',
    'tipo_pasajero',
])]
class Pasajero extends Model
{
    /** @use HasFactory<PasajeroFactory> */
    use HasFactory;

    /**
     * Obtiene la reserva a la que pertenece el pasajero.
     *
     * @return BelongsTo<Reserva, $this>
     */
    public function reserva(): BelongsTo
    {
        return $this->belongsTo(Reserva::class, 'id_reserva', 'id_reserva');
    }

    /**
     * Obtiene el boleto del pasajero.
     *
     * @return HasOne<Boleto, $this>
     */
    public function boleto(): HasOne
    {
        return $this->hasOne(Boleto::class, 'id_pasajero', 'id_pasajero');
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
        ];
    }
}
