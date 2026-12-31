<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vagón asignado a un viaje, con su número de asientos.
 *
 * @property int $id_vagon
 * @property int $id_viaje
 * @property int $numero
 * @property int $capacidad
 */
#[Table('vagones', key: 'id_vagon')]
#[Fillable(['id_viaje', 'numero', 'capacidad'])]
class Vagon extends Model
{
    /**
     * Obtiene el viaje al que está asignado.
     *
     * @return BelongsTo<Viaje, $this>
     */
    public function viaje(): BelongsTo
    {
        return $this->belongsTo(Viaje::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Obtiene los asientos del vagón.
     *
     * @return HasMany<InventarioAsiento, $this>
     */
    public function asientos(): HasMany
    {
        return $this->hasMany(InventarioAsiento::class, 'id_vagon', 'id_vagon');
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'capacidad' => 'integer',
        ];
    }
}
