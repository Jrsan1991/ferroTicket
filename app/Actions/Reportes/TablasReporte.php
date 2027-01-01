<?php

namespace App\Actions\Reportes;

/**
 * Las tablas de un reporte, tal como las imprimen el PDF y la hoja de cálculo.
 *
 * Cada celda es un par [valor, tipo] y cada columna un trío [título, ancho en puntos para
 * PDF, ancho en caracteres para XLSX].
 *
 * @phpstan-type Celda array{0: string|int|float|null, 1: 'texto'|'entero'|'importe'|'porcentaje'}
 * @phpstan-type Tabla array{hoja: string, titulo: string, columnas: list<array{0: string, 1: int, 2: int}>, filas: list<list<Celda>>, total: list<Celda>|null}
 */
class TablasReporte
{
    /**
     * @param  array<string, mixed>  $reporte
     * @return list<Tabla>
     */
    public function __invoke(array $reporte): array
    {
        $resumen = $reporte['resumen'];
        $cuadre = $reporte['cuadre'];
        $agrupado = mb_strtolower(FiltrosReporte::AGRUPACIONES[$reporte['filtros']['agrupar']]);

        $tablas = [
            $this->indicadores('Resumen', 'Resumen del periodo', [
                ['Órdenes de compra', $resumen['ordenes'], 'entero'],
                ['Boletos vendidos', $resumen['boletos'], 'entero'],
                ['Boletos anulados después de la venta', $resumen['boletos_anulados'], 'entero'],
                ['Ingresos brutos', $resumen['ingresos_brutos'], 'importe'],
                ['IVA incluido en los ingresos', $resumen['iva'], 'importe'],
                ['Devoluciones', $resumen['devoluciones'], 'importe'],
                ['Ingreso neto', $resumen['ingreso_neto'], 'importe'],
                ['Ocupación', $resumen['ocupacion_porcentaje'], 'porcentaje'],
            ]),
            $this->indicadores('Resumen', 'Cuadre con los registros financieros', [
                ['Ventas revisadas', $cuadre['ordenes_revisadas'], 'entero'],
                ['Vendido (órdenes completas)', $cuadre['vendido'], 'importe'],
                ['Cobrado', $cuadre['cobrado'], 'importe'],
                ['Facturado', $cuadre['facturado'], 'importe'],
                ['Devuelto', $cuadre['devuelto'], 'importe'],
                ['Abonos de órdenes pendientes', $cuadre['anticipos'], 'importe'],
                ['Resultado', match (count($cuadre['diferencias'])) {
                    0 => 'Sin diferencias',
                    1 => '1 diferencia',
                    default => count($cuadre['diferencias']).' diferencias',
                }, 'texto'],
            ]),
            [
                'hoja' => 'Ventas',
                'titulo' => "Ventas por {$agrupado}",
                'columnas' => [
                    [FiltrosReporte::AGRUPACIONES[$reporte['filtros']['agrupar']], 175, 40],
                    ['Órdenes', 55, 10],
                    ['Boletos', 55, 10],
                    ['Brutos', 80, 16],
                    ['Devuelto', 70, 16],
                    ['Neto', 80, 16],
                ],
                'filas' => array_map(fn (array $fila): array => [
                    [$fila['etiqueta'], 'texto'],
                    ...$this->cifrasDeVenta($fila),
                ], array_values($reporte['ventas']['filas'])),
                'total' => [['Total', 'texto'], ...$this->cifrasDeVenta($reporte['ventas']['totales'])],
            ],
            [
                'hoja' => 'Ocupación',
                'titulo' => 'Ocupación por ruta (viajes que salen en el periodo)',
                'columnas' => [['Ruta', 235, 40], ['Viajes', 60, 10], ['Capacidad', 75, 12], ['Boletos', 65, 10], ['Ocupación', 80, 12]],
                'filas' => array_map(fn (array $fila): array => [
                    [$fila['ruta'], 'texto'],
                    ...$this->cifrasDeOcupacion($fila),
                ], array_values($reporte['ocupacion']['filas'])),
                'total' => [['Total', 'texto'], ...$this->cifrasDeOcupacion($reporte['ocupacion']['totales'])],
            ],
            [
                'hoja' => 'Procedencia',
                'titulo' => 'Procedencia de los visitantes (provincia de la cédula o pasaporte)',
                'columnas' => [['Procedencia', 355, 44], ['Boletos', 80, 10], ['Porcentaje', 80, 12]],
                'filas' => array_map(fn (array $fila): array => [
                    [$fila['procedencia'], 'texto'],
                    [$fila['boletos'], 'entero'],
                    [$fila['porcentaje'], 'porcentaje'],
                ], array_values($reporte['procedencia']['filas'])),
                'total' => null,
            ],
        ];

        if (! $cuadre['cuadra']) {
            $tablas[] = [
                'hoja' => 'Diferencias',
                'titulo' => 'Diferencias por revisar',
                'columnas' => [['Reserva', 95, 18], ['Motivo', 240, 58], ['Vendido', 60, 14], ['Cobrado', 60, 14], ['Facturado', 60, 14]],
                'filas' => array_map(fn (array $fila): array => [
                    [$fila['codigo_reserva'], 'texto'],
                    [$fila['motivo'], 'texto'],
                    [$fila['vendido'], 'importe'],
                    [$fila['cobrado'], 'importe'],
                    [$fila['facturado'], 'importe'],
                ], array_values($cuadre['diferencias'])),
                'total' => null,
            ];
        }

        return $tablas;
    }

    /**
     * @param  list<array{0: string, 1: string|int|float|null, 2: 'texto'|'entero'|'importe'|'porcentaje'}>  $indicadores
     * @return Tabla
     */
    protected function indicadores(string $hoja, string $titulo, array $indicadores): array
    {
        return [
            'hoja' => $hoja,
            'titulo' => $titulo,
            'columnas' => [['Concepto', 355, 44], ['Valor', 160, 18]],
            'filas' => array_map(fn (array $fila): array => [[$fila[0], 'texto'], [$fila[1], $fila[2]]], $indicadores),
            'total' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return list<Celda>
     */
    protected function cifrasDeVenta(array $fila): array
    {
        return [
            [$fila['ordenes'], 'entero'],
            [$fila['boletos'], 'entero'],
            [$fila['ingresos_brutos'], 'importe'],
            [$fila['devoluciones'], 'importe'],
            [$fila['ingreso_neto'], 'importe'],
        ];
    }

    /**
     * @param  array<string, mixed>  $fila
     * @return list<Celda>
     */
    protected function cifrasDeOcupacion(array $fila): array
    {
        return [
            [$fila['viajes'], 'entero'],
            [$fila['capacidad'], 'entero'],
            [$fila['boletos'], 'entero'],
            [$fila['porcentaje'], 'porcentaje'],
        ];
    }
}
