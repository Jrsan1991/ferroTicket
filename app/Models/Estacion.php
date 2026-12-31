<?php

namespace App\Models;

use Database\Factories\EstacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id_estacion
 * @property string $nombre
 * @property string|null $referencia
 * @property string $estado
 */
#[Table('estaciones', key: 'id_estacion')]
#[Fillable([
    'nombre',
    'referencia',
    'estado',
])]
class Estacion extends Model
{
    /** @use HasFactory<EstacionFactory> */
    use HasFactory;

    /**
     * Estados posibles de una estación.
     *
     * @var list<string>
     */
    public const ESTADOS = ['Activa', 'Inactiva'];

    /**
     * Valores predeterminados de los atributos del modelo, acordes con los valores por defecto de la base de datos.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'Activa',
    ];

    /**
     * Obtiene las rutas que incluyen esta estación como parada.
     *
     * @return BelongsToMany<RutaFerroviaria, $this>
     */
    public function rutas(): BelongsToMany
    {
        return $this->belongsToMany(RutaFerroviaria::class, 'ruta_paradas', 'id_estacion', 'id_ruta')
            ->withPivot('orden');
    }

    /**
     * Filtra la consulta para incluir únicamente las estaciones activas.
     *
     * @param  Builder<Estacion>  $query
     */
    #[Scope]
    protected function activas(Builder $query): void
    {
        $query->where('estado', 'Activa');
    }

    /**
     * Busca una estación por su nombre sin distinguir mayúsculas.
     *
     * La comparación se hace en PHP porque LOWER() de SQLite no convierte las letras acentuadas.
     */
    public static function buscarPorNombre(string $nombre): ?self
    {
        $buscado = mb_strtolower($nombre);

        return static::query()->get()->first(fn (self $estacion): bool => mb_strtolower($estacion->nombre) === $buscado);
    }
}
