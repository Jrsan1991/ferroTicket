<?php

namespace App\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Registros con período de vigencia que se versionan para conservar su historial.
 *
 * El modelo debe tener las columnas fecha_inicio_vigencia, fecha_fin_vigencia y activa.
 * Los días se evalúan en la zona horaria del ferrocarril.
 */
trait TieneVigencia
{
    /**
     * Obtiene la fecha de hoy en la zona horaria del ferrocarril.
     */
    public static function hoy(): string
    {
        return now(config('ferrocarril.zona_horaria'))->toDateString();
    }

    /**
     * Filtra los registros activos que rigen en la fecha indicada.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function vigentes(Builder $query, ?CarbonInterface $fecha = null): void
    {
        $dia = $fecha === null
            ? self::hoy()
            : $fecha->copy()->setTimezone(config('ferrocarril.zona_horaria'))->toDateString();

        $query->where('activa', true)
            ->whereDate('fecha_inicio_vigencia', '<=', $dia)
            ->where(fn (Builder $query) => $query
                ->whereNull('fecha_fin_vigencia')
                ->orWhereDate('fecha_fin_vigencia', '>=', $dia));
    }

    /**
     * Indica si el registro ya empezó a regir y por tanto no debe sobrescribirse.
     */
    public function tieneHistorial(): bool
    {
        return $this->fecha_inicio_vigencia->toDateString() <= self::hoy();
    }

    /**
     * Cierra la vigencia de este registro y guarda los cambios como una versión nueva.
     *
     * La versión nueva rige desde hoy, o desde la fecha futura que se indique.
     *
     * @param  array<string, mixed>  $cambios
     * @param  string  $campo  Campo del formulario al que se asocia el rechazo.
     *
     * @throws ValidationException
     */
    public function nuevaVersion(array $cambios, string $campo): static
    {
        $hoy = self::hoy();
        $anteriorInicio = $this->fecha_inicio_vigencia->toDateString();
        $anteriorFin = $this->fecha_fin_vigencia?->toDateString();

        if ($anteriorFin !== null && $anteriorFin < $hoy) {
            throw ValidationException::withMessages([
                $campo => 'Este registro ya no está vigente; crea uno nuevo en lugar de modificarlo.',
            ]);
        }

        $pedido = isset($cambios['fecha_inicio_vigencia'])
            ? CarbonImmutable::parse($cambios['fecha_inicio_vigencia'])->toDateString()
            : $hoy;
        $inicio = max($pedido, $hoy);

        $fin = array_key_exists('fecha_fin_vigencia', $cambios)
            ? ($cambios['fecha_fin_vigencia'] === null ? null : CarbonImmutable::parse($cambios['fecha_fin_vigencia'])->toDateString())
            : $anteriorFin;

        if ($fin !== null && $fin < $inicio) {
            throw ValidationException::withMessages([
                'fecha_fin_vigencia' => 'La fecha de fin de vigencia debe ser igual o posterior a la de inicio.',
            ]);
        }

        $nueva = $this->replicate()->fill([
            ...$cambios,
            'fecha_inicio_vigencia' => $inicio,
            'fecha_fin_vigencia' => $fin,
        ]);

        if ($inicio > $anteriorInicio) {
            $visperas = CarbonImmutable::parse($inicio)->subDay()->toDateString();
            $this->fill(['fecha_fin_vigencia' => $anteriorFin === null ? $visperas : min($anteriorFin, $visperas)]);
        } else {
            // Se reemplaza el mismo día en que empezó: la versión anterior deja de aplicarse.
            $this->fill(['activa' => false, 'fecha_fin_vigencia' => $anteriorInicio]);
        }

        $this->save();
        $nueva->save();

        return $nueva;
    }
}
