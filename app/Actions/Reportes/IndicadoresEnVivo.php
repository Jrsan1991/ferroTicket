<?php

namespace App\Actions\Reportes;

use App\Models\RegistroAbordaje;
use Carbon\CarbonImmutable;

/**
 * Los indicadores del tablero (RF-08.4). Salen del mismo cálculo que los reportes, así que
 * las cifras de uno y otro siempre coinciden, y se leen en vivo: una venta o un abordaje
 * aparecen en la siguiente consulta.
 */
class IndicadoresEnVivo
{
    /**
     * @var array<string, string>
     */
    public const PERIODOS = [
        'hoy' => 'Hoy',
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        'mes' => 'Este mes',
        'anio' => 'Este año',
    ];

    public const PERIODO_INICIAL = '30d';

    public function __construct(protected GenerarReporte $reporte) {}

    /**
     * @return array<string, mixed>
     */
    public function __invoke(string $periodo): array
    {
        $zona = config('ferrocarril.zona_horaria');
        $hoy = CarbonImmutable::now($zona)->startOfDay();
        $desde = match ($periodo) {
            'hoy' => $hoy,
            '7d' => $hoy->subDays(6),
            'mes' => $hoy->startOfMonth(),
            'anio' => $hoy->startOfYear(),
            default => $hoy->subDays(29),
        };
        // Un año día por día no se lee: se muestra por meses.
        $agrupar = $periodo === 'anio' ? 'mes' : 'dia';
        $filtros = new FiltrosReporte($desde, $hoy->endOfDay(), agrupar: $agrupar);
        $datos = $this->reporte->indicadores($filtros, [$agrupar, 'ruta', 'canal']);

        return [
            'periodo' => $periodo,
            'desde' => $desde->toDateString(),
            'hasta' => $hoy->toDateString(),
            'actualizado_en' => CarbonImmutable::now($zona)->toIso8601String(),
            'kpis' => [
                ...$datos['totales'],
                'ocupacion_porcentaje' => $datos['ocupacion']['totales']['porcentaje'],
                'abordados' => RegistroAbordaje::whereBetween('fecha_hora_abordaje', $filtros->limitesUtc())->count(),
            ],
            'serie' => $this->serie($datos['grupos'][$agrupar], $desde, $hoy, $agrupar),
            'rutas' => $datos['grupos']['ruta'],
            'canales' => $datos['grupos']['canal'],
            'ocupacion' => $datos['ocupacion']['filas'],
            'procedencia' => array_slice($datos['procedencia'], 0, 8),
        ];
    }

    /**
     * Un punto por día (o por mes), también los que no tuvieron ventas.
     *
     * @param  list<array<string, int|string>>  $filas
     * @return list<array{clave: string, etiqueta: string, ingreso_neto: string, boletos: int}>
     */
    protected function serie(array $filas, CarbonImmutable $desde, CarbonImmutable $hasta, string $agrupar): array
    {
        $porClave = array_column($filas, null, 'clave');
        $puntos = [];
        $porMes = $agrupar === 'mes';

        for ($dia = $desde; $dia <= $hasta; $dia = $porMes ? $dia->addMonthNoOverflow()->startOfMonth() : $dia->addDay()) {
            $clave = $dia->format($porMes ? 'Y-m' : 'Y-m-d');
            $puntos[] = [
                'clave' => $clave,
                'etiqueta' => $porMes ? $dia->settings(['locale' => 'es'])->translatedFormat('M Y') : $dia->format('d/m'),
                'ingreso_neto' => (string) ($porClave[$clave]['ingreso_neto'] ?? '0.00'),
                'boletos' => (int) ($porClave[$clave]['boletos'] ?? 0),
            ];
        }

        return $puntos;
    }
}
