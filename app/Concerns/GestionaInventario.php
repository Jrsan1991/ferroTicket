<?php

namespace App\Concerns;

use App\Models\Boleto;
use App\Models\InventarioAsiento;
use App\Models\ReservaTemporal;
use App\Models\Vagon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Inventario de asientos de un viaje, repartido en vagones.
 *
 * "asientos_disponibles" es el número de asientos libres; se recalcula en cada cambio.
 * Un cupo está comprometido cuando tiene un boleto.
 */
trait GestionaInventario
{
    /**
     * Obtiene los vagones del viaje en su orden.
     *
     * @return HasMany<Vagon, $this>
     */
    public function vagones(): HasMany
    {
        return $this->hasMany(Vagon::class, 'id_viaje', 'id_viaje')->orderBy('numero');
    }

    /**
     * Obtiene todos los asientos del viaje.
     *
     * @return HasMany<InventarioAsiento, $this>
     */
    public function asientos(): HasMany
    {
        return $this->hasMany(InventarioAsiento::class, 'id_viaje', 'id_viaje');
    }

    /**
     * Reparte la capacidad de un viaje nuevo en vagones y bloquea los cupos no disponibles.
     */
    public function generarInventario(): void
    {
        DB::transaction(function (): void {
            $porVagon = (int) config('ferrocarril.asientos_por_vagon');
            $libres = min($this->asientos_disponibles, $this->capacidad_total);
            $capacidades = [];

            for ($resto = $this->capacidad_total; $resto > 0; $resto -= $porVagon) {
                $capacidades[count($capacidades) + 1] = min($porVagon, $resto);
            }

            $this->configurarVagones($capacidades);
            $this->fijarDisponibles($libres);
        });
    }

    /**
     * Deja el viaje con los vagones indicados, sin tocar los asientos comprometidos.
     *
     * @param  array<int, int>  $capacidades  Capacidad por número de vagón.
     * @param  string  $campo  Campo del formulario al que se asocia el rechazo.
     *
     * @throws ValidationException
     */
    public function configurarVagones(array $capacidades, string $campo = 'vagones'): void
    {
        DB::transaction(function () use ($capacidades, $campo): void {
            $vagones = $this->vagonesConComprometidos()->keyBy('numero');

            foreach ($vagones as $numero => $vagon) {
                $comprometidos = (int) $vagon->getAttribute('comprometidos');

                if ($comprometidos > ($capacidades[$numero] ?? 0)) {
                    throw ValidationException::withMessages([
                        $campo => "No se puede reducir el aforo: el vagón {$numero} tiene {$this->cuposEnTexto($comprometidos)}.",
                    ]);
                }
            }

            foreach ($vagones->except(array_keys($capacidades)) as $sobrante) {
                $sobrante->delete();
            }

            foreach ($capacidades as $numero => $capacidad) {
                $vagon = $vagones[$numero] ?? $this->vagones()->create(['numero' => $numero, 'capacidad' => 0]);
                $this->ajustarAsientos($vagon, $capacidad);
            }

            $this->forceFill(['capacidad_total' => array_sum($capacidades)]);
            $this->sincronizarDisponibles();
        });
    }

    /**
     * Cambia la capacidad total quitando o agregando asientos desde el último vagón.
     *
     * @throws ValidationException
     */
    public function redimensionar(int $capacidad): void
    {
        $comprometidos = $this->cuposComprometidos();

        if ($capacidad < $comprometidos) {
            throw ValidationException::withMessages([
                'capacidad_total' => "No se puede reducir el aforo por debajo de {$this->cuposEnTexto($comprometidos)}.",
            ]);
        }

        $porVagon = (int) config('ferrocarril.asientos_por_vagon');
        $vagones = $this->vagonesConComprometidos();
        $capacidades = $vagones->pluck('capacidad', 'numero')->all();
        $diferencia = $capacidad - array_sum($capacidades);

        foreach ($vagones->sortByDesc('numero') as $vagon) {
            if ($diferencia >= 0) {
                break;
            }

            $quita = min(-$diferencia, $vagon->capacidad - (int) $vagon->getAttribute('comprometidos'));
            $capacidades[$vagon->numero] -= $quita;
            $diferencia += $quita;
        }

        $ultimo = (int) $vagones->max('numero');

        if ($diferencia > 0 && $ultimo > 0) {
            $agrega = max(0, min($diferencia, $porVagon - $capacidades[$ultimo]));
            $capacidades[$ultimo] += $agrega;
            $diferencia -= $agrega;
        }

        while ($diferencia > 0) {
            $capacidades[++$ultimo] = min($porVagon, $diferencia);
            $diferencia -= $capacidades[$ultimo];
        }

        $this->configurarVagones(array_filter($capacidades), 'capacidad_total');
    }

    /**
     * Fija cuántos asientos quedan a la venta, bloqueando o liberando cupos sin boleto.
     *
     * @throws ValidationException
     */
    public function fijarDisponibles(int $libres): void
    {
        DB::transaction(function () use ($libres): void {
            $comprometidos = $this->cuposComprometidos();
            $bloquear = $this->capacidad_total - $comprometidos - $libres;

            if ($bloquear < 0) {
                $maximo = $this->capacidad_total - $comprometidos;

                throw ValidationException::withMessages([
                    'asientos_disponibles' => "No pueden quedar más de {$maximo} asientos disponibles: hay {$this->cuposEnTexto($comprometidos)}.",
                ]);
            }

            $bloqueados = $this->asientos()->whereNull('id_boleto')->where('estado', InventarioAsiento::RESERVADO)->count();

            if ($bloquear !== $bloqueados) {
                [$desde, $hacia] = $bloquear > $bloqueados
                    ? [InventarioAsiento::LIBRE, InventarioAsiento::RESERVADO]
                    : [InventarioAsiento::RESERVADO, InventarioAsiento::LIBRE];

                $ids = $this->asientos()
                    ->whereNull('id_boleto')
                    ->where('estado', $desde)
                    ->orderByDesc('id_asiento')
                    ->limit(abs($bloquear - $bloqueados))
                    ->pluck('id_asiento');

                InventarioAsiento::whereKey($ids)->update(['estado' => $hacia]);
            }

            $this->sincronizarDisponibles();
        });
    }

    /**
     * Ocupa un asiento por cada boleto: los indicados o, si no se indican, los primeros
     * libres en orden de vagón y número.
     *
     * Nunca toma un asiento que otro comprador tiene retenido.
     *
     * @param  iterable<int, Boleto>  $boletos
     * @param  array<int, int>|null  $idsAsiento  En el mismo orden que los boletos.
     * @param  string|null  $token  Retención propia, cuyos asientos sí pueden ocuparse.
     *
     * @throws ValidationException
     */
    public function asignarAsientos(iterable $boletos, ?array $idsAsiento = null, ?string $token = null): void
    {
        DB::transaction(function () use ($boletos, $idsAsiento, $token): void {
            $boletos = collect($boletos)->values();

            if ($idsAsiento === null) {
                $asientos = $this->asientosALaVenta($token)
                    ->orderBy(Vagon::select('numero')->whereColumn('vagones.id_vagon', 'inventario_asientos.id_vagon'))
                    ->orderBy('numero')
                    ->limit($boletos->count())
                    ->lockForUpdate()
                    ->get();

                if ($asientos->count() < $boletos->count()) {
                    throw ValidationException::withMessages([
                        'pasajeros' => $this->mensajeSinCupo($asientos->count()),
                    ]);
                }
            } else {
                $disponibles = $this->asientosALaVenta($token)->whereKey($idsAsiento)->lockForUpdate()->get()->keyBy('id_asiento');

                if ($disponibles->count() !== $boletos->count() || count($idsAsiento) !== $boletos->count()) {
                    throw $this->asientoYaTomado();
                }

                $asientos = collect($idsAsiento)->map(fn (int $id) => $disponibles[$id])->values();
            }

            foreach ($boletos as $indice => $boleto) {
                // Solo ocupa el asiento si sigue libre: así dos ventas simultáneas no comparten cupo.
                $ocupado = InventarioAsiento::whereKey($asientos[$indice]->id_asiento)
                    ->where('estado', InventarioAsiento::LIBRE)
                    ->update([
                        'estado' => InventarioAsiento::estadoPara($boleto),
                        'id_boleto' => $boleto->id_boleto,
                    ]);

                if ($ocupado !== 1) {
                    throw $this->asientoYaTomado();
                }
            }

            $this->sincronizarDisponibles();
        });
    }

    /**
     * Cuenta los asientos que pueden venderse ahora, sin los que otros tienen retenidos.
     */
    public function cuposALaVenta(?string $token = null): int
    {
        return $this->asientosALaVenta($token)->count();
    }

    /**
     * Describe cada asiento tal como lo ve un comprador: Libre, Seleccionado (retenido
     * por él), Bloqueado (retenido o reservado por otro) o Vendido.
     *
     * @return array<int, array{numero: int, asientos: array<int, array{id_asiento: int, numero: int, estado: string}>}>
     */
    public function mapaDeAsientos(?string $token = null): array
    {
        $retenidos = ReservaTemporal::query()->vigentes()
            ->where('id_viaje', $this->id_viaje)
            ->pluck('token', 'id_asiento');

        return $this->vagones()
            ->with(['asientos' => fn ($query) => $query->orderBy('numero')])
            ->get()
            ->map(fn (Vagon $vagon): array => [
                'numero' => $vagon->numero,
                'asientos' => $vagon->asientos->map(fn (InventarioAsiento $asiento): array => [
                    'id_asiento' => $asiento->id_asiento,
                    'numero' => $asiento->numero,
                    'estado' => match (true) {
                        $asiento->estado === InventarioAsiento::VENDIDO => 'Vendido',
                        $asiento->estado === InventarioAsiento::RESERVADO => 'Bloqueado',
                        ! $retenidos->has($asiento->id_asiento) => 'Libre',
                        $retenidos[$asiento->id_asiento] === $token => 'Seleccionado',
                        default => 'Bloqueado',
                    },
                ])->all(),
            ])
            ->all();
    }

    /**
     * Marca como vendidos los asientos de los boletos indicados.
     *
     * @param  array<int, int>  $idsBoletos
     */
    public function venderAsientos(array $idsBoletos): void
    {
        $this->asientos()->whereIn('id_boleto', $idsBoletos)->update(['estado' => InventarioAsiento::VENDIDO]);
    }

    /**
     * Libera los asientos de los boletos indicados.
     *
     * @param  array<int, int>  $idsBoletos
     */
    public function liberarAsientos(array $idsBoletos): void
    {
        $this->asientos()->whereIn('id_boleto', $idsBoletos)->update([
            'estado' => InventarioAsiento::LIBRE,
            'id_boleto' => null,
        ]);

        $this->sincronizarDisponibles();
    }

    /**
     * Cuenta los asientos que ya tienen boleto.
     */
    public function cuposComprometidos(): int
    {
        return $this->asientos()->whereNotNull('id_boleto')->count();
    }

    /**
     * Actualiza el contador de asientos libres a partir del inventario.
     */
    public function sincronizarDisponibles(): void
    {
        $this->forceFill([
            'asientos_disponibles' => $this->asientos()->where('estado', InventarioAsiento::LIBRE)->count(),
        ])->saveQuietly();
    }

    /**
     * Obtiene los vagones con la cantidad de asientos comprometidos de cada uno.
     *
     * @return Collection<int, Vagon>
     */
    protected function vagonesConComprometidos()
    {
        return $this->vagones()
            ->withCount(['asientos as comprometidos' => fn (Builder $query) => $query->whereNotNull('id_boleto')])
            ->get();
    }

    /**
     * Agrega o quita asientos hasta que el vagón tenga la capacidad indicada.
     *
     * Primero se quitan los libres y luego los bloqueados, empezando por los números más altos.
     */
    protected function ajustarAsientos(Vagon $vagon, int $capacidad): void
    {
        $actuales = $vagon->asientos()->count();

        if ($capacidad > $actuales) {
            $ultimo = (int) $vagon->asientos()->max('numero');
            $ahora = now();

            $filas = array_map(fn (int $numero): array => [
                'id_vagon' => $vagon->id_vagon,
                'id_viaje' => $vagon->id_viaje,
                'numero' => $numero,
                'estado' => InventarioAsiento::LIBRE,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ], range($ultimo + 1, $ultimo + $capacidad - $actuales));

            foreach (array_chunk($filas, 500) as $lote) {
                InventarioAsiento::insert($lote);
            }
        }

        if ($capacidad < $actuales) {
            $ids = $vagon->asientos()
                ->whereNull('id_boleto')
                ->orderBy('estado') // "Libre" va antes que "Reservado"
                ->orderByDesc('numero')
                ->limit($actuales - $capacidad)
                ->pluck('id_asiento');

            InventarioAsiento::whereKey($ids)->delete();
        }

        $vagon->update(['capacidad' => $capacidad]);
    }

    /**
     * Describe una cantidad de cupos comprometidos.
     */
    protected function cuposEnTexto(int $cantidad): string
    {
        return $cantidad === 1 ? '1 cupo ya comprometido' : "{$cantidad} cupos ya comprometidos";
    }

    /**
     * Explica que no alcanzan los asientos a la venta.
     */
    public function mensajeSinCupo(int $libres): string
    {
        return $libres === 1 ? 'Solo queda 1 asiento disponible.' : "Solo quedan {$libres} asientos disponibles.";
    }

    /**
     * Rechazo de un asiento que dejó de estar disponible entre que se eligió y se compró.
     */
    protected function asientoYaTomado(): ValidationException
    {
        return ValidationException::withMessages([
            'asientos' => 'Alguno de los asientos elegidos ya no está disponible. Elige otro.',
        ]);
    }

    /**
     * Los asientos libres que nadie más tiene retenidos.
     *
     * @return HasMany<InventarioAsiento, $this>
     */
    protected function asientosALaVenta(?string $token = null): HasMany
    {
        $ajenos = ReservaTemporal::query()->vigentes()->where('id_viaje', $this->id_viaje)->select('id_asiento');

        if ($token !== null) {
            $ajenos->where('token', '!=', $token);
        }

        return $this->asientos()
            ->where('estado', InventarioAsiento::LIBRE)
            ->whereNotIn('id_asiento', $ajenos);
    }
}
