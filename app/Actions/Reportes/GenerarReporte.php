<?php

namespace App\Actions\Reportes;

use App\Models\FacturaElectronica;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/**
 * Arma un reporte operativo y comercial. La vista previa y los tres archivos exportados salen
 * de este mismo resultado, así que siempre coinciden.
 *
 * Las ventas se cuentan por su fecha de venta y la ocupación por la fecha de salida del viaje.
 * Los importes salen de las ventas y devoluciones registradas, se operan en centavos y se
 * reparten entre los boletos de cada venta de modo que las partes siempre sumen el total.
 *
 * @phpstan-type Suma array{ordenes: int, boletos: int, bruto: int, devuelto: int}
 * @phpstan-type Diferencia array{codigo_reserva: string, motivo: string, vendido: string, cobrado: string, facturado: string|null}
 * @phpstan-type Totales array{ordenes: int, boletos: int, ingresos_brutos: string, devoluciones: string, ingreso_neto: string}
 */
class GenerarReporte
{
    public const TITULO = 'Reporte operativo y comercial';

    private const SIN_VENTAS = ['ordenes' => 0, 'boletos' => 0, 'bruto' => 0, 'devuelto' => 0];

    /**
     * Provincia que emitió una cédula, según sus dos primeros dígitos.
     */
    private const PROVINCIAS = [
        '01' => 'Azuay', '02' => 'Bolívar', '03' => 'Cañar', '04' => 'Carchi', '05' => 'Cotopaxi',
        '06' => 'Chimborazo', '07' => 'El Oro', '08' => 'Esmeraldas', '09' => 'Guayas', '10' => 'Imbabura',
        '11' => 'Loja', '12' => 'Los Ríos', '13' => 'Manabí', '14' => 'Morona Santiago', '15' => 'Napo',
        '16' => 'Pastaza', '17' => 'Pichincha', '18' => 'Tungurahua', '19' => 'Zamora Chinchipe',
        '20' => 'Galápagos', '21' => 'Sucumbíos', '22' => 'Orellana', '23' => 'Santo Domingo de los Tsáchilas',
        '24' => 'Santa Elena', '30' => 'Cédula emitida en el exterior',
    ];

    /**
     * @return array<string, mixed>
     */
    public function __invoke(FiltrosReporte $filtros): array
    {
        $zona = config('ferrocarril.zona_horaria');
        $rutas = RutaFerroviaria::query()->pluck('nombre', 'id_ruta')->all();
        $ventas = $this->acumularVentas($filtros, [$filtros->agrupar]);
        $totales = $this->cifras($ventas['totales']);
        $ocupacion = $this->ocupacion($filtros, $rutas);

        return [
            'titulo' => self::TITULO,
            'fecha_corte' => CarbonImmutable::now($zona)->toIso8601String(),
            'zona_horaria' => $zona,
            'moneda' => 'USD',
            'filtros' => [
                'desde' => $filtros->desde->toDateString(),
                'hasta' => $filtros->hasta->toDateString(),
                'id_ruta' => $filtros->idRuta,
                'ruta' => $filtros->idRuta === null ? null : ($rutas[$filtros->idRuta] ?? null),
                'tarifa' => $filtros->tarifa,
                'canal' => $filtros->canal,
                'agrupar' => $filtros->agrupar,
            ],
            'resumen' => [
                ...$totales,
                'iva' => $this->importe($ventas['iva']),
                'boletos_anulados' => $ventas['anulados'],
                'ocupacion_porcentaje' => $ocupacion['totales']['porcentaje'],
            ],
            'ventas' => [
                'filas' => $this->filasDeVentas($ventas['grupos'][$filtros->agrupar] ?? [], $filtros->agrupar, $rutas),
                'totales' => $totales,
            ],
            'ocupacion' => $ocupacion,
            'procedencia' => ['filas' => $this->procedencia($ventas['procedencia'])],
            'cuadre' => $ventas['cuadre'],
        ];
    }

    /**
     * Las cifras del tablero: lo mismo que un reporte, agrupado de varias formas a la vez y
     * sin el cuadre. Al salir del mismo cálculo, no pueden contradecirse.
     *
     * @param  list<string>  $dimensiones  Claves de FiltrosReporte::AGRUPACIONES.
     * @return array{totales: Totales, grupos: array<string, list<array<string, int|string>>>, ocupacion: array{filas: array<int, array{id_ruta: int, ruta: string, viajes: int, capacidad: int, boletos: int, porcentaje: float}>, totales: array{viajes: int, capacidad: int, boletos: int, porcentaje: float}}, procedencia: list<array{procedencia: string, boletos: int, porcentaje: float}>}
     */
    public function indicadores(FiltrosReporte $filtros, array $dimensiones): array
    {
        $rutas = RutaFerroviaria::query()->pluck('nombre', 'id_ruta')->all();
        $ventas = $this->acumularVentas($filtros, $dimensiones, conCuadre: false);
        $grupos = [];

        foreach ($dimensiones as $dimension) {
            $grupos[$dimension] = $this->filasDeVentas($ventas['grupos'][$dimension] ?? [], $dimension, $rutas);
        }

        return [
            'totales' => $this->cifras($ventas['totales']),
            'grupos' => $grupos,
            'ocupacion' => $this->ocupacion($filtros, $rutas),
            'procedencia' => $this->procedencia($ventas['procedencia']),
        ];
    }

    /**
     * Recorre las ventas una por una y va sumando, sin cargar el periodo entero en memoria.
     * De paso contrasta cada una con lo cobrado y facturado.
     *
     * @param  list<string>  $dimensiones  Por qué agrupar; todas se llenan en la misma pasada.
     * @return array{totales: Suma, grupos: array<string, array<array-key, Suma>>, iva: int, anulados: int, procedencia: array<string, int>, cuadre: array<string, mixed>|null}
     */
    protected function acumularVentas(FiltrosReporte $filtros, array $dimensiones, bool $conCuadre = true): array
    {
        $devueltos = $this->sumasPorReserva(Reembolso::query()->where('estado', Reembolso::PROCESADO), 'monto', $filtros);
        $cobrados = $conCuadre ? $this->sumasPorReserva(Pago::query()->where('estado_pago', 'Aprobado'), 'monto', $filtros) : [];
        $facturados = $conCuadre ? $this->sumasPorReserva(FacturaElectronica::query(), 'importe_total', $filtros) : [];
        $utc = new DateTimeZone('UTC');
        $zona = new DateTimeZone(config('ferrocarril.zona_horaria'));

        $totales = self::SIN_VENTAS;
        $grupos = [];
        $procedencia = [];
        $iva = 0;
        $anulados = 0;
        $revisado = ['vendido' => 0, 'cobrado' => 0, 'facturado' => 0, 'devuelto' => 0];
        $diferencias = [];
        // Solo al filtrar o agrupar por tarifa hay que repartir cada venta entre sus boletos.
        $porTarifa = $filtros->tarifa !== null || in_array('tarifa', $dimensiones, true);
        $diaLocal = fn (string $fecha): string => (new DateTimeImmutable($fecha, $utc))->setTimezone($zona)->format('Y-m-d');

        foreach ($this->ventas($filtros) as $filas) {
            $venta = $filas[0];
            $reserva = (int) $venta->id_reserva;
            $monto = Tarifa::aCentesimas((string) $venta->monto_venta);
            $impuesto = Tarifa::aCentesimas((string) $venta->monto_impuesto);
            $devuelto = $devueltos[$reserva] ?? 0;
            $boletos = 0;

            foreach ($filas as $fila) {
                if ($fila->id_boleto === null || ($filtros->tarifa !== null && $fila->tipo_pasajero !== $filtros->tarifa)) {
                    continue;
                }

                $boletos++;
                $origen = $this->origen($fila);
                $procedencia[$origen] = ($procedencia[$origen] ?? 0) + 1;
                $anulados += (int) ($fila->estado_boleto === 'Anulado');
            }

            // Cada parte va a un grupo distinto: una por categoría, o la venta completa.
            $partes = $porTarifa
                ? $this->porCategoria($filas, $filtros->tarifa, $monto, $impuesto, $devuelto)
                : [['tipo' => '', 'boletos' => $boletos, 'bruto' => $monto, 'iva' => $impuesto, 'devuelto' => $devuelto]];

            // Con un filtro de tarifa, la venta sin esa categoría no entra en el reporte.
            if ($partes === []) {
                continue;
            }

            foreach ($dimensiones as $dimension) {
                $tocados = [];

                foreach ($partes as $parte) {
                    $clave = match ($dimension) {
                        'ruta' => (int) $venta->id_ruta,
                        'tarifa' => $parte['tipo'],
                        'canal' => (string) $venta->canal,
                        'mes' => substr($diaLocal($venta->fecha_venta), 0, 7),
                        default => $diaLocal($venta->fecha_venta),
                    };
                    $suma = $grupos[$dimension][$clave] ?? self::SIN_VENTAS;
                    // Una orden repartida en varias partes cuenta una sola vez en cada grupo.
                    $suma['ordenes'] += isset($tocados[$clave]) ? 0 : 1;
                    $suma['boletos'] += $parte['boletos'];
                    $suma['bruto'] += $parte['bruto'];
                    $suma['devuelto'] += $parte['devuelto'];
                    $grupos[$dimension][$clave] = $suma;
                    $tocados[$clave] = true;
                }
            }

            foreach ($partes as $parte) {
                $totales['boletos'] += $parte['boletos'];
                $totales['bruto'] += $parte['bruto'];
                $totales['devuelto'] += $parte['devuelto'];
                $iva += $parte['iva'];
            }

            $totales['ordenes']++;

            if (! $conCuadre) {
                continue;
            }

            // El cuadre compara la orden completa.
            $cobrado = $cobrados[$reserva] ?? 0;
            $facturado = $facturados[$reserva] ?? null;
            $revisado['vendido'] += $monto;
            $revisado['cobrado'] += $cobrado;
            $revisado['facturado'] += $facturado ?? 0;
            $revisado['devuelto'] += $devuelto;

            $motivos = array_keys(array_filter([
                'El cobro aprobado no coincide con la venta' => $cobrado !== $monto,
                'La venta no tiene factura' => $facturado === null,
                'La factura no coincide con la venta' => $facturado !== null && $facturado !== $monto,
                'Se devolvió más de lo cobrado' => $devuelto > $cobrado,
            ]));

            foreach ($motivos as $motivo) {
                $diferencias[] = $this->diferencia((string) $venta->codigo_reserva, $motivo, $monto, $cobrado, $facturado);
            }
        }

        return [
            'totales' => $totales,
            'grupos' => $grupos,
            'iva' => $iva,
            'anulados' => $anulados,
            'procedencia' => $procedencia,
            'cuadre' => $conCuadre ? $this->cuadre($filtros, $totales['ordenes'], $revisado, $diferencias) : null,
        ];
    }

    /**
     * Las ventas vigentes del periodo, una por una y con sus boletos.
     *
     * @return Generator<int, non-empty-list<stdClass>>
     */
    protected function ventas(FiltrosReporte $filtros): Generator
    {
        // Ordenadas por fecha, que tiene índice, las filas de cada venta llegan juntas.
        $consulta = DB::table('reporte_ventas_boletos')
            ->whereBetween('fecha_venta', $filtros->limitesUtc())
            ->when($filtros->canal, fn (Builder $consulta, string $canal) => $consulta->where('canal', $canal))
            ->when($filtros->idRuta, fn (Builder $consulta, int $ruta) => $consulta->where('id_ruta', $ruta))
            ->orderBy('fecha_venta')
            ->orderBy('id_venta')
            ->orderBy('id_boleto');
        $filas = [];

        foreach ($consulta->cursor() as $fila) {
            if ($filas !== [] && $filas[0]->id_venta !== $fila->id_venta) {
                yield $filas;
                $filas = [];
            }

            $filas[] = $fila;
        }

        if ($filas !== []) {
            yield $filas;
        }
    }

    /**
     * Reparte los importes de una venta entre sus boletos, según su precio, y los agrupa por
     * categoría de pasajero. Una venta sin boletos conserva su importe en una parte sin categoría.
     *
     * @param  non-empty-list<stdClass>  $filas
     * @return list<array{tipo: string, boletos: int, bruto: int, iva: int, devuelto: int}>
     */
    protected function porCategoria(array $filas, ?string $tarifa, int $monto, int $impuesto, int $devuelto): array
    {
        $precios = array_map(
            fn (stdClass $fila): int => $fila->id_boleto === null ? 0 : Tarifa::aCentesimas((string) $fila->precio),
            $filas,
        );
        $brutos = $this->repartir($monto, $precios);
        $impuestos = $this->repartir($impuesto, $precios);
        $devoluciones = $this->repartir($devuelto, $precios);
        $partes = [];

        foreach ($filas as $indice => $fila) {
            $tipo = $fila->id_boleto === null ? '' : (string) $fila->tipo_pasajero;

            if ($tarifa !== null && $tipo !== $tarifa) {
                continue;
            }

            $partes[$tipo] ??= ['tipo' => $tipo, 'boletos' => 0, 'bruto' => 0, 'iva' => 0, 'devuelto' => 0];
            $partes[$tipo]['boletos'] += (int) ($fila->id_boleto !== null);
            $partes[$tipo]['bruto'] += $brutos[$indice];
            $partes[$tipo]['iva'] += $impuestos[$indice];
            $partes[$tipo]['devuelto'] += $devoluciones[$indice];
        }

        return array_values($partes);
    }

    /**
     * Centavos que suma cada orden vendida en el periodo.
     *
     * @template TModel of Model
     *
     * @param  EloquentBuilder<TModel>  $consulta
     * @param  'monto'|'importe_total'  $columna
     * @return array<int, int>
     */
    protected function sumasPorReserva(EloquentBuilder $consulta, string $columna, FiltrosReporte $filtros): array
    {
        $vendidas = DB::table('ventas')
            ->where('estado', 'Registrada')
            ->whereBetween('fecha_venta', $filtros->limitesUtc())
            ->select('id_reserva');

        return $consulta->whereIn('id_reserva', $vendidas)
            ->selectRaw("id_reserva, SUM({$columna}) AS total")
            ->groupBy('id_reserva')
            ->toBase()
            ->pluck('total', 'id_reserva')
            ->map(fn (mixed $total): int => Tarifa::aCentesimas((string) $total))
            ->all();
    }

    /**
     * Reparte un importe en proporción a cada peso sin perder ni crear centavos.
     *
     * @param  list<int>  $pesos
     * @return list<int>
     */
    protected function repartir(int $total, array $pesos): array
    {
        if (count($pesos) === 1) {
            return [$total];
        }

        $suma = array_sum($pesos);

        if ($suma === 0) {
            $pesos = array_fill(0, count($pesos), 1);
            $suma = count($pesos);
        }

        $partes = [];
        $restos = [];

        foreach ($pesos as $indice => $peso) {
            $partes[$indice] = intdiv($total * $peso, $suma);
            $restos[$indice] = ($total * $peso) % $suma;
        }

        // Los centavos sobrantes van a las partes con mayor resto.
        arsort($restos);

        foreach (array_slice(array_keys($restos), 0, $total - array_sum($partes)) as $indice) {
            $partes[$indice]++;
        }

        return array_values($partes);
    }

    /**
     * @param  Suma  $suma
     * @return Totales
     */
    protected function cifras(array $suma): array
    {
        return [
            'ordenes' => $suma['ordenes'],
            'boletos' => $suma['boletos'],
            'ingresos_brutos' => $this->importe($suma['bruto']),
            'devoluciones' => $this->importe($suma['devuelto']),
            'ingreso_neto' => $this->importe($suma['bruto'] - $suma['devuelto']),
        ];
    }

    /**
     * @param  array<array-key, Suma>  $grupos
     * @param  array<int, string>  $rutas
     * @return list<array<string, int|string>>
     */
    protected function filasDeVentas(array $grupos, string $agrupar, array $rutas): array
    {
        $filas = [];

        foreach ($grupos as $clave => $suma) {
            $filas[] = [
                'clave' => (string) $clave,
                'etiqueta' => $this->etiqueta($agrupar, (string) $clave, $rutas),
                ...$this->cifras($suma),
            ];
        }

        // Las fechas van en orden de calendario; lo demás, de mayor a menor ingreso.
        usort($filas, in_array($agrupar, ['dia', 'mes'], true)
            ? fn (array $una, array $otra): int => $una['clave'] <=> $otra['clave']
            : fn (array $una, array $otra): int => (float) $otra['ingreso_neto'] <=> (float) $una['ingreso_neto']);

        return $filas;
    }

    /**
     * @param  array<int, string>  $rutas
     */
    protected function etiqueta(string $agrupar, string $clave, array $rutas): string
    {
        return match ($agrupar) {
            'ruta' => $rutas[(int) $clave] ?? "Ruta {$clave}",
            'tarifa' => $clave === '' ? 'Sin boletos' : Tarifa::etiquetaTipo($clave),
            'dia' => CarbonImmutable::parse($clave)->format('d/m/Y'),
            'mes' => Str::ucfirst(CarbonImmutable::parse("{$clave}-01")->settings(['locale' => 'es'])->translatedFormat('F Y')),
            default => $clave,
        };
    }

    /**
     * Ocupación por ruta de los viajes que salen en el periodo, se hayan vendido cuando sea.
     *
     * @param  array<int, string>  $rutas
     * @return array{filas: array<int, array{id_ruta: int, ruta: string, viajes: int, capacidad: int, boletos: int, porcentaje: float}>, totales: array{viajes: int, capacidad: int, boletos: int, porcentaje: float}}
     */
    protected function ocupacion(FiltrosReporte $filtros, array $rutas): array
    {
        $porRuta = fn (string $origen): Builder => DB::table($origen)
            ->whereBetween('fecha_hora_salida', $filtros->limitesUtc())
            ->whereNotIn('estado_viaje', Viaje::ESTADOS_SIN_CONVOY)
            ->when($filtros->idRuta, fn (Builder $consulta, int $ruta) => $consulta->where('id_ruta', $ruta))
            ->groupBy('id_ruta');

        $vendidos = $porRuta('reporte_boletos_ocupacion')
            ->when($filtros->canal, fn (Builder $consulta, string $canal) => $consulta->where('canal', $canal))
            ->when($filtros->tarifa, fn (Builder $consulta, string $tarifa) => $consulta->where('tipo_pasajero', $tarifa))
            ->selectRaw('id_ruta, COUNT(*) AS boletos')
            ->pluck('boletos', 'id_ruta');

        $filas = $porRuta('viajes')
            ->selectRaw('id_ruta, COUNT(*) AS viajes, SUM(capacidad_total) AS capacidad')
            ->get()
            ->map(function (stdClass $ruta) use ($rutas, $vendidos): array {
                $capacidad = (int) $ruta->capacidad;
                $boletos = (int) ($vendidos[$ruta->id_ruta] ?? 0);

                return [
                    'id_ruta' => (int) $ruta->id_ruta,
                    'ruta' => (string) ($rutas[$ruta->id_ruta] ?? "Ruta {$ruta->id_ruta}"),
                    'viajes' => (int) $ruta->viajes,
                    'capacidad' => $capacidad,
                    'boletos' => $boletos,
                    'porcentaje' => $this->porcentaje($boletos, $capacidad),
                ];
            })
            ->sortBy('ruta')
            ->values();

        $capacidad = (int) $filas->sum('capacidad');
        $boletos = (int) $filas->sum('boletos');

        return [
            'filas' => $filas->all(),
            'totales' => [
                'viajes' => (int) $filas->sum('viajes'),
                'capacidad' => $capacidad,
                'boletos' => $boletos,
                'porcentaje' => $this->porcentaje($boletos, $capacidad),
            ],
        ];
    }

    /**
     * @param  array<string, int>  $boletos  Cantidad por lugar de origen.
     * @return list<array{procedencia: string, boletos: int, porcentaje: float}>
     */
    protected function procedencia(array $boletos): array
    {
        arsort($boletos);
        $total = array_sum($boletos);
        $filas = [];

        foreach ($boletos as $origen => $cantidad) {
            $filas[] = [
                'procedencia' => (string) $origen,
                'boletos' => $cantidad,
                'porcentaje' => $this->porcentaje($cantidad, $total),
            ];
        }

        return $filas;
    }

    protected function origen(stdClass $boleto): string
    {
        if ($boleto->tipo_documento === 'Pasaporte') {
            return 'Extranjero (pasaporte)';
        }

        return self::PROVINCIAS[(string) $boleto->prefijo_documento] ?? 'Sin identificar';
    }

    /**
     * Completa el cuadre buscando cobros del periodo que ninguna venta respalda.
     *
     * @param  array{vendido: int, cobrado: int, facturado: int, devuelto: int}  $revisado
     * @param  list<Diferencia>  $diferencias
     * @return array<string, mixed>
     */
    protected function cuadre(FiltrosReporte $filtros, int $ventas, array $revisado, array $diferencias): array
    {
        $anticipos = 0;

        foreach ($this->cobrosSinVenta($filtros) as $reserva) {
            $cobrado = Tarifa::aCentesimas((string) $reserva->getAttribute('cobrado'));

            // Un abono de una orden que aún puede completarse no es una diferencia.
            if ($reserva->estado_reserva === 'Pendiente') {
                $anticipos += $cobrado;

                continue;
            }

            if ($cobrado > Tarifa::aCentesimas((string) $reserva->getAttribute('comprometido'))) {
                $motivo = $reserva->estado_reserva === 'Confirmada'
                    ? 'Orden confirmada sin venta registrada'
                    : 'Cobro de una orden cancelada sin devolución registrada';
                $diferencias[] = $this->diferencia($reserva->codigo_reserva, $motivo, 0, $cobrado, null);
            }
        }

        return [
            'ordenes_revisadas' => $ventas,
            'vendido' => $this->importe($revisado['vendido']),
            'cobrado' => $this->importe($revisado['cobrado']),
            'facturado' => $this->importe($revisado['facturado']),
            'devuelto' => $this->importe($revisado['devuelto']),
            'anticipos' => $this->importe($anticipos),
            'diferencias' => $diferencias,
            'cuadra' => $diferencias === [],
        ];
    }

    /**
     * Órdenes con cobros aprobados en el periodo y sin una venta vigente.
     *
     * @return EloquentCollection<int, Reserva>
     */
    protected function cobrosSinVenta(FiltrosReporte $filtros): EloquentCollection
    {
        $conCobro = Pago::query()
            ->where('estado_pago', 'Aprobado')
            ->whereBetween('fecha_pago', $filtros->limitesUtc())
            ->select('id_reserva');

        return Reserva::query()
            ->whereIn('id_reserva', $conCobro)
            ->whereDoesntHave('venta', fn (EloquentBuilder $venta) => $venta->where('estado', 'Registrada'))
            ->when($filtros->canal, fn (EloquentBuilder $consulta, string $canal) => $consulta->where('canal', $canal))
            ->when($filtros->idRuta, fn (EloquentBuilder $consulta, int $ruta) => $consulta->whereRelation('viaje', 'id_ruta', $ruta))
            ->withSum(['pagos as cobrado' => fn (EloquentBuilder $pagos) => $pagos->where('estado_pago', 'Aprobado')], 'monto')
            ->withSum(['reembolsos as comprometido' => fn (EloquentBuilder $reembolsos) => $reembolsos->where('estado', '!=', Reembolso::RECHAZADO)], 'monto')
            ->orderBy('id_reserva')
            ->get();
    }

    /**
     * @return array{codigo_reserva: string, motivo: string, vendido: string, cobrado: string, facturado: string|null}
     */
    protected function diferencia(string $codigo, string $motivo, int $vendido, int $cobrado, ?int $facturado): array
    {
        return [
            'codigo_reserva' => $codigo,
            'motivo' => $motivo,
            'vendido' => $this->importe($vendido),
            'cobrado' => $this->importe($cobrado),
            'facturado' => $facturado === null ? null : $this->importe($facturado),
        ];
    }

    protected function porcentaje(int $parte, int $total): float
    {
        return $total > 0 ? round($parte * 100 / $total, 2) : 0.0;
    }

    protected function importe(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }
}
