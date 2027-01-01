<?php

namespace App\Actions\Documentos;

use Closure;

/**
 * Generador mínimo de PDF: páginas A4 con texto Helvetica y rectángulos.
 *
 * Alcanza para boletos y comprobantes sin añadir dependencias al proyecto. Las medidas
 * están en puntos y el origen es la esquina superior izquierda.
 */
class DocumentoPdf
{
    public const ANCHO = 595.28;

    public const ALTO = 841.89;

    /**
     * @var list<string>
     */
    protected array $paginas = [''];

    /**
     * @param  array{0: int, 1: int, 2: int}  $color
     */
    public function rectangulo(float $x, float $y, float $ancho, float $alto, array $color = [0, 0, 0]): void
    {
        $this->escribir(sprintf(
            '%s rg %.2F %.2F %.2F %.2F re f',
            $this->color($color),
            $x,
            self::ALTO - $y - $alto,
            $ancho,
            $alto,
        ));
    }

    /**
     * @param  float  $y  Línea base del texto, medida desde arriba.
     * @param  array{0: int, 1: int, 2: int}  $color
     */
    public function texto(float $x, float $y, string $texto, float $tamano = 10, bool $negrita = false, array $color = [33, 33, 33]): void
    {
        $this->escribir(sprintf(
            'BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET',
            $negrita ? 'F2' : 'F1',
            $tamano,
            $this->color($color),
            $x,
            self::ALTO - $y,
            $this->escapar($texto),
        ));
    }

    /**
     * Texto alineado a la derecha. El ancho se estima, con exactitud para cifras.
     */
    public function textoDerecha(float $xDerecha, float $y, string $texto, float $tamano = 10, bool $negrita = false): void
    {
        $this->texto($xDerecha - $this->anchoAproximado($texto, $tamano), $y, $texto, $tamano, $negrita);
    }

    public function nuevaPagina(): void
    {
        $this->paginas[] = '';
    }

    /**
     * Dibuja en cada página ya escrita, por ejemplo para numerarlas al terminar.
     * Lo que se dibuje no puede abrir páginas nuevas.
     *
     * @param  Closure(int, int): void  $dibujar  Recibe el número de página y el total.
     */
    public function enCadaPagina(Closure $dibujar): void
    {
        $escritas = $this->paginas;
        $paginas = [];

        foreach ($escritas as $indice => $contenido) {
            // Mientras se dibuja, la única página es la que se está completando.
            $this->paginas = [$contenido];
            $dibujar($indice + 1, count($escritas));
            $paginas[] = $this->paginas[0];
        }

        $this->paginas = $paginas;
    }

    /**
     * Devuelve el documento terminado.
     */
    public function salida(): string
    {
        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $hijos = [];

        foreach ($this->paginas as $indice => $contenido) {
            $pagina = 5 + $indice * 2;
            $hijos[] = "{$pagina} 0 R";
            $objetos[$pagina] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::ANCHO,
                self::ALTO,
                $pagina + 1,
            );
            $objetos[$pagina + 1] = '<< /Length '.strlen($contenido)." >>\nstream\n{$contenido}\nendstream";
        }

        $objetos[2] = '<< /Type /Pages /Kids ['.implode(' ', $hijos).'] /Count '.count($hijos).' >>';
        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = [];

        foreach ($objetos as $numero => $cuerpo) {
            $posiciones[] = strlen($pdf);
            $pdf .= "{$numero} 0 obj\n{$cuerpo}\nendobj\n";
        }

        $inicio = strlen($pdf);
        $total = count($objetos) + 1;
        $pdf .= "xref\n0 {$total}\n0000000000 65535 f \n";

        foreach ($posiciones as $posicion) {
            $pdf .= sprintf("%010d 00000 n \n", $posicion);
        }

        return $pdf."trailer\n<< /Size {$total} /Root 1 0 R >>\nstartxref\n{$inicio}\n%%EOF\n";
    }

    protected function escribir(string $instruccion): void
    {
        $ultima = array_pop($this->paginas) ?? '';
        $this->paginas[] = $ultima.$instruccion."\n";
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $color
     */
    protected function color(array $color): string
    {
        return sprintf('%.3F %.3F %.3F', $color[0] / 255, $color[1] / 255, $color[2] / 255);
    }

    /**
     * Las fuentes base usan Windows-1252, que cubre las tildes y la eñe.
     */
    protected function escapar(string $texto): string
    {
        $texto = str_replace(['→', "\r", "\n"], ['-', ' ', ' '], $texto);
        $convertido = iconv('UTF-8', 'Windows-1252//TRANSLIT', $texto);

        return strtr($convertido === false ? '?' : $convertido, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    }

    protected function anchoAproximado(string $texto, float $tamano): float
    {
        $milesimas = 0;

        foreach (mb_str_split($texto) as $caracter) {
            $milesimas += match ($caracter) {
                '.', ',', ' ', ':' => 278,
                '-' => 333,
                '%' => 889,
                default => 556,
            };
        }

        return $milesimas * $tamano / 1000;
    }
}
