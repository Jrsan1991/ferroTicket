<?php

namespace App\Models;

use Database\Factories\RutaFerroviariaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id_ruta
 * @property string $codigo_ruta
 * @property string $nombre
 * @property string $estacion_origen
 * @property string $estacion_destino
 * @property string|null $paradas_intermedias
 * @property float $distancia_km
 * @property string $estado_ruta
 */
#[Table('rutas_ferroviarias', key: 'id_ruta')]
#[Fillable([
    'codigo_ruta',
    'nombre',
    'estacion_origen',
    'estacion_destino',
    'paradas_intermedias',
    'distancia_km',
    'estado_ruta',
])]
class RutaFerroviaria extends Model
{
    /** @use HasFactory<RutaFerroviariaFactory> */
    use HasFactory;

    /**
     * Obtiene los viajes programados en esta ruta ferroviaria.
     *
     * @return HasMany<Viaje, $this>
     */
    public function viajes(): HasMany
    {
        return $this->hasMany(Viaje::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene los atractivos turísticos a lo largo de esta ruta ferroviaria.
     *
     * @return HasMany<AtractivoTuristico, $this>
     */
    public function atractivos(): HasMany
    {
        return $this->hasMany(AtractivoTuristico::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene las tarifas definidas para esta ruta ferroviaria.
     *
     * @return HasMany<Tarifa, $this>
     */
    public function tarifas(): HasMany
    {
        return $this->hasMany(Tarifa::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Filtra la consulta para incluir únicamente las rutas activas.
     *
     * @param  Builder<RutaFerroviaria>  $query
     */
    #[Scope]
    protected function activas(Builder $query): void
    {
        $query->where('estado_ruta', 'Activa');
    }

    /**
     * Marca la ruta como inactiva.
     */
    public function desactivarRuta(): bool
    {
        return $this->update(['estado_ruta' => 'Inactiva']);
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'distancia_km' => 'float',
        ];
    }
}
