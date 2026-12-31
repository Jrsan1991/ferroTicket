<?php

namespace App\Models;

use Database\Factories\RutaFerroviariaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id_ruta
 * @property string $codigo_ruta
 * @property string $nombre
 * @property string $estacion_origen
 * @property string $estacion_destino
 * @property float $distancia_km
 * @property string $estado_ruta
 */
#[Table('rutas_ferroviarias', key: 'id_ruta')]
#[Fillable([
    'codigo_ruta',
    'nombre',
    'estacion_origen',
    'estacion_destino',
    'distancia_km',
    'estado_ruta',
])]
class RutaFerroviaria extends Model
{
    /** @use HasFactory<RutaFerroviariaFactory> */
    use HasFactory;

    /**
     * Obtiene las estaciones de la ruta en su orden de recorrido.
     *
     * La primera parada es el origen y la última el destino.
     *
     * @return BelongsToMany<Estacion, $this>
     */
    public function paradas(): BelongsToMany
    {
        return $this->belongsToMany(Estacion::class, 'ruta_paradas', 'id_ruta', 'id_estacion')
            ->withPivot('orden')
            ->orderByPivot('orden');
    }

    /**
     * Reemplaza las paradas de la ruta respetando el orden recibido.
     *
     * @param  array<int, int|string>  $idsEstaciones
     */
    public function definirParadas(array $idsEstaciones): void
    {
        DB::transaction(function () use ($idsEstaciones): void {
            $this->paradas()->detach();

            foreach (array_values($idsEstaciones) as $posicion => $idEstacion) {
                $this->paradas()->attach($idEstacion, ['orden' => $posicion + 1]);
            }

            $this->sincronizarExtremos();
        });
    }

    /**
     * Copia en la ruta el nombre de su primera y su última parada.
     */
    public function sincronizarExtremos(): void
    {
        $paradas = $this->paradas()->get();
        $this->setRelation('paradas', $paradas);

        if ($paradas->count() < 2) {
            return;
        }

        $this->update([
            'estacion_origen' => $paradas->first()->nombre,
            'estacion_destino' => $paradas->last()->nombre,
        ]);
    }

    /**
     * Determina si la ruta tiene viajes en curso o por salir, lo que impide darla de baja.
     */
    public function tieneViajesActivos(): bool
    {
        return $this->viajes()->activos()->exists();
    }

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
