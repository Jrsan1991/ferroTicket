<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\FrecuenciaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Salida recurrente: la misma hora en ciertos días de la semana dentro de un rango de fechas.
 *
 * @property int $id_frecuencia
 * @property int $id_ruta
 * @property string $convoy
 * @property string $hora_salida
 * @property int $duracion_minutos
 * @property array<int, int> $dias_semana
 * @property Carbon $fecha_inicio
 * @property Carbon $fecha_fin
 * @property int $capacidad_total
 * @property string $precio_base
 */
#[Table('frecuencias', key: 'id_frecuencia')]
#[Fillable([
    'id_ruta',
    'convoy',
    'hora_salida',
    'duracion_minutos',
    'dias_semana',
    'fecha_inicio',
    'fecha_fin',
    'capacidad_total',
    'precio_base',
])]
class Frecuencia extends Model
{
    /** @use HasFactory<FrecuenciaFactory> */
    use HasFactory;

    /**
     * Días que puede abarcar como máximo una programación masiva.
     */
    public const MAX_DIAS = 92;

    /**
     * Obtiene la ruta que recorre esta frecuencia.
     *
     * @return BelongsTo<RutaFerroviaria, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(RutaFerroviaria::class, 'id_ruta', 'id_ruta');
    }

    /**
     * Obtiene los viajes generados por esta frecuencia.
     *
     * @return HasMany<Viaje, $this>
     */
    public function viajes(): HasMany
    {
        return $this->hasMany(Viaje::class, 'id_frecuencia', 'id_frecuencia');
    }

    /**
     * Calcula las salidas todavía futuras de la frecuencia, en UTC.
     *
     * @return list<array{salida: CarbonImmutable, llegada: CarbonImmutable}>
     */
    public function salidas(): array
    {
        $zona = config('ferrocarril.zona_horaria');
        $ultimoDia = $this->fecha_fin->toDateString();
        $salidas = [];

        for ($dia = CarbonImmutable::parse($this->fecha_inicio->toDateString(), $zona); $dia->toDateString() <= $ultimoDia; $dia = $dia->addDay()) {
            if (! in_array($dia->dayOfWeekIso, $this->dias_semana, true)) {
                continue;
            }

            $salida = CarbonImmutable::parse("{$dia->toDateString()} {$this->hora_salida}", $zona)->utc();

            if ($salida->isFuture()) {
                $salidas[] = ['salida' => $salida, 'llegada' => $salida->addMinutes($this->duracion_minutos)];
            }
        }

        return $salidas;
    }

    /**
     * Obtiene los atributos que deben convertirse de tipo.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duracion_minutos' => 'integer',
            'dias_semana' => 'array',
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'capacidad_total' => 'integer',
            'precio_base' => 'decimal:2',
        ];
    }
}
