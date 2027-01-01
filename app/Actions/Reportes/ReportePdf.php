<?php

namespace App\Actions\Reportes;

use App\Actions\Documentos\DocumentoPdf;
use Carbon\CarbonImmutable;

/**
 * Plantilla institucional del reporte en PDF: encabezado oficial, filtros, fecha de corte,
 * tablas con sus totales y páginas numeradas.
 *
 * @phpstan-import-type Tabla from TablasReporte
 * @phpstan-import-type Celda from TablasReporte
 */
class ReportePdf
{
    private const IZQUIERDA = 40;

    private const ANCHO = 515;

    // Bajo esta altura se pasa de página, dejando sitio al pie.
    private const LIMITE = 780;

    public function __construct(protected TablasReporte $tablas) {}

    /**
     * @param  array<string, mixed>  $reporte
     */
    public function __invoke(array $reporte, string $generadoPor): string
    {
        $emisor = config('facturacion.emisor');
        $corte = CarbonImmutable::parse($reporte['fecha_corte'])->setTimezone($reporte['zona_horaria'])->format('d/m/Y H:i');
        $pdf = new DocumentoPdf;

        $pdf->texto(self::IZQUIERDA, 50, $emisor['razon_social'], 14, true);
        $pdf->texto(self::IZQUIERDA, 65, "RUC: {$emisor['ruc']} - {$emisor['direccion']}", 9);
        $pdf->texto(self::IZQUIERDA, 90, $reporte['titulo'], 13, true);
        $y = 108;

        $encabezado = [
            ...FiltrosReporte::describir($reporte['filtros']),
            'Importes en' => $reporte['moneda'],
            'Fecha de corte' => "{$corte} (hora de Ecuador)",
            'Generado por' => $generadoPor,
        ];

        foreach ($encabezado as $etiqueta => $valor) {
            $pdf->texto(self::IZQUIERDA, $y, "{$etiqueta}:", 9, true);
            $pdf->texto(self::IZQUIERDA + 90, $y, $valor, 9);
            $y += 13;
        }

        $y += 12;

        foreach (($this->tablas)($reporte) as $tabla) {
            $y = $this->tabla($pdf, $y, $tabla);
        }

        $pdf->enCadaPagina(function (int $pagina, int $total) use ($pdf, $corte, $emisor): void {
            $pdf->rectangulo(self::IZQUIERDA, 800, self::ANCHO, 0.6, [180, 180, 180]);
            $pdf->texto(self::IZQUIERDA, 814, "{$emisor['nombre_comercial']} - FerroTicket Libertad. Datos al {$corte}.", 8);
            $pdf->textoDerecha(self::IZQUIERDA + self::ANCHO, 814, "Página {$pagina} de {$total}", 8);
        });

        return $pdf->salida();
    }

    /**
     * Dibuja una tabla desde la altura indicada y devuelve dónde termina.
     *
     * @param  Tabla  $tabla
     */
    protected function tabla(DocumentoPdf $pdf, float $y, array $tabla): float
    {
        // El título no puede quedar solo al pie de una página.
        if ($y + 70 > self::LIMITE) {
            $pdf->nuevaPagina();
            $y = 50;
        }

        $pdf->texto(self::IZQUIERDA, $y, $tabla['titulo'], 11, true);
        $y = $this->encabezado($pdf, $y + 20, $tabla);

        if ($tabla['filas'] === []) {
            $pdf->texto(self::IZQUIERDA + 6, $y, 'Sin datos con estos filtros.', 9);

            return $y + 30;
        }

        $filas = $tabla['total'] === null ? $tabla['filas'] : [...$tabla['filas'], $tabla['total']];

        foreach ($filas as $numero => $celdas) {
            $esTotal = $tabla['total'] !== null && $numero === count($filas) - 1;
            // Los textos largos ocupan los renglones que necesiten.
            $renglones = array_map(
                fn (array $celda, array $columna): array => $celda[1] === 'texto'
                    ? explode("\n", wordwrap((string) $celda[0], (int) ($columna[1] / 4.8), "\n"))
                    : [$this->formatear($celda)],
                $celdas,
                $tabla['columnas'],
            );
            $alto = max([1, ...array_map(count(...), $renglones)]);

            if ($y + $alto * 11 > self::LIMITE) {
                $pdf->nuevaPagina();
                $y = $this->encabezado($pdf, 55, $tabla);
            }

            if ($esTotal) {
                $pdf->rectangulo(self::IZQUIERDA, $y - 9.5, self::ANCHO, 0.8, [90, 90, 90]);
            }

            $x = self::IZQUIERDA;

            foreach ($celdas as $indice => $celda) {
                $ancho = $tabla['columnas'][$indice][1];

                foreach ($renglones[$indice] as $linea => $texto) {
                    // La primera columna es la etiqueta; las cifras se alinean a la derecha.
                    if ($indice === 0 || ($celda[1] === 'texto' && $tabla['hoja'] === 'Diferencias')) {
                        $pdf->texto($x + 6, $y + $linea * 11, $texto, 9, $esTotal);
                    } else {
                        $pdf->textoDerecha($x + $ancho - 6, $y + $linea * 11, $texto, 9, $esTotal);
                    }
                }

                $x += $ancho;
            }

            $y += 2 + $alto * 11;
        }

        return $y + 16;
    }

    /**
     * @param  Tabla  $tabla
     */
    protected function encabezado(DocumentoPdf $pdf, float $y, array $tabla): float
    {
        $pdf->rectangulo(self::IZQUIERDA, $y - 12, self::ANCHO, 17, [238, 238, 238]);
        $x = self::IZQUIERDA;

        foreach ($tabla['columnas'] as $indice => [$titulo, $ancho]) {
            if ($indice === 0 || ($tabla['hoja'] === 'Diferencias' && $indice === 1)) {
                $pdf->texto($x + 6, $y, $titulo, 9, true);
            } else {
                $pdf->textoDerecha($x + $ancho - 6, $y, $titulo, 9, true);
            }

            $x += $ancho;
        }

        return $y + 18;
    }

    /**
     * @param  Celda  $celda
     */
    protected function formatear(array $celda): string
    {
        [$valor, $tipo] = $celda;

        if ($valor === null) {
            return '-';
        }

        return match ($tipo) {
            'entero' => number_format((int) $valor, 0, ',', '.'),
            'importe' => number_format((float) $valor, 2, ',', '.'),
            'porcentaje' => number_format((float) $valor, 2, ',', '.').' %',
            default => (string) $valor,
        };
    }
}
