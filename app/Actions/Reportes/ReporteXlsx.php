<?php

namespace App\Actions\Reportes;

use App\Actions\Documentos\DocumentoXlsx;
use Carbon\CarbonImmutable;

/**
 * Plantilla institucional del reporte en XLSX: una hoja por tema, cada una con el encabezado
 * oficial, los filtros aplicados, la fecha de corte y sus totales.
 *
 * @phpstan-import-type Tabla from TablasReporte
 * @phpstan-import-type Celda from TablasReporte
 */
class ReporteXlsx
{
    public function __construct(protected TablasReporte $tablas) {}

    /**
     * @param  array<string, mixed>  $reporte
     */
    public function __invoke(array $reporte, string $generadoPor): string
    {
        $emisor = config('facturacion.emisor');
        $corte = CarbonImmutable::parse($reporte['fecha_corte'])->setTimezone($reporte['zona_horaria'])->format('d/m/Y H:i');
        $libro = new DocumentoXlsx;

        $encabezado = [
            [[$emisor['razon_social'], DocumentoXlsx::TITULO]],
            [[$reporte['titulo'], DocumentoXlsx::NEGRITA]],
            ['RUC', (string) $emisor['ruc']],
            ...array_map(
                fn (string $etiqueta, string $valor): array => [$etiqueta, $valor],
                array_keys(FiltrosReporte::describir($reporte['filtros'])),
                array_values(FiltrosReporte::describir($reporte['filtros'])),
            ),
            ['Importes en', $reporte['moneda']],
            ['Fecha de corte', "{$corte} (hora de Ecuador)"],
            ['Generado por', $generadoPor],
        ];

        $hojas = [];

        foreach (($this->tablas)($reporte) as $tabla) {
            $hojas[$tabla['hoja']][] = $tabla;
        }

        foreach ($hojas as $hoja => $tablas) {
            $filas = $encabezado;

            foreach ($tablas as $tabla) {
                array_push($filas, [], ...$this->filas($tabla));
            }

            $libro->hoja($hoja, $filas, array_column($tablas[0]['columnas'], 2));
        }

        return $libro->salida($reporte['titulo'], $emisor['razon_social']);
    }

    /**
     * @param  Tabla  $tabla
     * @return list<list<mixed>>
     */
    protected function filas(array $tabla): array
    {
        // Como en el PDF: la etiqueta (y el motivo de una diferencia) a la izquierda, lo demás a la derecha.
        $aLaDerecha = fn (int $indice): bool => $indice > 0 && ! ($tabla['hoja'] === 'Diferencias' && $indice === 1);

        $filas = [
            [[$tabla['titulo'], DocumentoXlsx::NEGRITA]],
            array_map(
                fn (array $columna, int $indice): array => [
                    $columna[0],
                    $aLaDerecha($indice) ? DocumentoXlsx::ENCABEZADO_DERECHA : DocumentoXlsx::ENCABEZADO,
                ],
                $tabla['columnas'],
                array_keys($tabla['columnas']),
            ),
        ];

        foreach ($tabla['filas'] as $celdas) {
            $filas[] = array_map(
                fn (array $celda, int $indice): array => $this->celda($celda, false, $aLaDerecha($indice)),
                $celdas,
                array_keys($celdas),
            );
        }

        if ($tabla['total'] !== null) {
            $filas[] = array_map(fn (array $celda): array => $this->celda($celda, true, false), $tabla['total']);
        }

        return $filas;
    }

    /**
     * Convierte una cifra del reporte en número de verdad, para que Excel pueda operar con ella.
     *
     * @param  Celda  $celda
     * @return array{0: string|int|float|null, 1: int}
     */
    protected function celda(array $celda, bool $esTotal, bool $aLaDerecha): array
    {
        [$valor, $tipo] = $celda;

        if ($valor === null) {
            return [null, DocumentoXlsx::TEXTO];
        }

        return match ($tipo) {
            'entero' => [(int) $valor, $esTotal ? DocumentoXlsx::ENTERO_TOTAL : DocumentoXlsx::ENTERO],
            'importe' => [(float) $valor, $esTotal ? DocumentoXlsx::IMPORTE_TOTAL : DocumentoXlsx::IMPORTE],
            // Excel guarda los porcentajes como fracción.
            'porcentaje' => [round((float) $valor / 100, 4), $esTotal ? DocumentoXlsx::PORCENTAJE_TOTAL : DocumentoXlsx::PORCENTAJE],
            default => [(string) $valor, match (true) {
                $esTotal => DocumentoXlsx::NEGRITA,
                $aLaDerecha => DocumentoXlsx::TEXTO_DERECHA,
                default => DocumentoXlsx::TEXTO,
            }],
        };
    }
}
