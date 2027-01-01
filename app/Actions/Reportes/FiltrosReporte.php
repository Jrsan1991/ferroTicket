<?php

namespace App\Actions\Reportes;

use App\Models\Tarifa;
use Carbon\CarbonImmutable;

/**
 * Lo que pide un reporte: periodo en días de Ecuador, ruta, categoría de tarifa, canal de
 * venta y cómo agrupar las ventas.
 */
final readonly class FiltrosReporte
{
    /**
     * @var array<string, string>
     */
    public const AGRUPACIONES = [
        'ruta' => 'Ruta',
        'tarifa' => 'Tarifa',
        'canal' => 'Canal de venta',
        'dia' => 'Día',
        'mes' => 'Mes',
    ];

    public function __construct(
        public CarbonImmutable $desde,
        public CarbonImmutable $hasta,
        public ?int $idRuta = null,
        public ?string $tarifa = null,
        public ?string $canal = null,
        public string $agrupar = 'ruta',
    ) {}

    /**
     * Sin fechas, el periodo va del primer día del mes hasta hoy.
     *
     * @param  array<string, mixed>  $datos  Ya validados.
     */
    public static function desdeDatos(array $datos): self
    {
        $zona = config('ferrocarril.zona_horaria');
        $hoy = CarbonImmutable::now($zona);
        $desde = isset($datos['desde']) ? CarbonImmutable::parse($datos['desde'], $zona) : null;
        // Un "desde" futuro sin "hasta" no puede dejar el periodo al revés.
        $hasta = isset($datos['hasta']) ? CarbonImmutable::parse($datos['hasta'], $zona) : $hoy->max($desde ?? $hoy);

        return new self(
            ($desde ?? $hasta->startOfMonth())->startOfDay(),
            $hasta->endOfDay(),
            isset($datos['id_ruta']) ? (int) $datos['id_ruta'] : null,
            $datos['tarifa'] ?? null,
            $datos['canal'] ?? null,
            $datos['agrupar'] ?? 'ruta',
        );
    }

    /**
     * Los límites del periodo tal como se guardan las fechas.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function limitesUtc(): array
    {
        return [$this->desde->utc(), $this->hasta->utc()];
    }

    /**
     * Los filtros aplicados como parámetros de consulta, para repetirlos al exportar.
     *
     * @return array<string, string|int>
     */
    public function parametros(): array
    {
        return array_filter([
            'desde' => $this->desde->toDateString(),
            'hasta' => $this->hasta->toDateString(),
            'id_ruta' => $this->idRuta,
            'tarifa' => $this->tarifa,
            'canal' => $this->canal,
            'agrupar' => $this->agrupar,
        ], fn (mixed $valor): bool => $valor !== null);
    }

    /**
     * Los filtros en palabras, como encabezado de los documentos exportados.
     *
     * @param  array<string, mixed>  $filtros  La sección "filtros" de un reporte.
     * @return array<string, string>
     */
    public static function describir(array $filtros): array
    {
        $dia = fn (string $fecha): string => CarbonImmutable::parse($fecha)->format('d/m/Y');

        return [
            'Periodo' => "{$dia($filtros['desde'])} al {$dia($filtros['hasta'])}",
            'Ruta' => $filtros['ruta'] ?? 'Todas',
            'Tarifa' => $filtros['tarifa'] === null ? 'Todas' : Tarifa::etiquetaTipo($filtros['tarifa']),
            'Canal de venta' => $filtros['canal'] ?? 'Todos',
            'Agrupado por' => self::AGRUPACIONES[$filtros['agrupar']],
        ];
    }
}
