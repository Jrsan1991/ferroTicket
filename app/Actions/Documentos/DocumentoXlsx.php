<?php

namespace App\Actions\Documentos;

/**
 * Generador mínimo de hojas de cálculo XLSX: texto, números y un juego fijo de estilos.
 *
 * Como DocumentoPdf, evita añadir dependencias. Escribe el contenedor ZIP con zlib, sin
 * necesitar la extensión zip de PHP.
 *
 * Cada celda es un valor suelto (texto sin formato) o un par [valor, estilo].
 */
class DocumentoXlsx
{
    // Índices de los estilos definidos en styles.xml.
    public const TEXTO = 0;

    public const TITULO = 1;

    public const ENCABEZADO = 2;

    public const ENTERO = 3;

    public const IMPORTE = 4;

    public const PORCENTAJE = 5;

    public const NEGRITA = 6;

    public const ENTERO_TOTAL = 7;

    public const IMPORTE_TOTAL = 8;

    public const PORCENTAJE_TOTAL = 9;

    public const ENCABEZADO_DERECHA = 10;

    public const TEXTO_DERECHA = 11;

    /**
     * @var list<array{nombre: string, filas: list<list<mixed>>, anchos: list<int>}>
     */
    protected array $hojas = [];

    /**
     * @param  list<list<mixed>>  $filas
     * @param  list<int>  $anchos  Ancho de cada columna, en caracteres.
     */
    public function hoja(string $nombre, array $filas, array $anchos = []): void
    {
        $this->hojas[] = [
            // Excel no admite estos signos ni más de 31 caracteres en el nombre.
            'nombre' => mb_substr(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $nombre), 0, 31),
            'filas' => $filas,
            'anchos' => $anchos,
        ];
    }

    /**
     * Devuelve el libro terminado.
     */
    public function salida(string $titulo, string $autor): string
    {
        $cabecera = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $relaciones = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $tipoHoja = 'application/vnd.openxmlformats-officedocument.spreadsheetml';
        $tipos = '';
        $hojas = '';
        $vinculos = '';
        $partes = [];

        foreach ($this->hojas as $indice => $hoja) {
            $numero = $indice + 1;
            $tipos .= "<Override PartName=\"/xl/worksheets/sheet{$numero}.xml\" ContentType=\"{$tipoHoja}.worksheet+xml\"/>";
            $hojas .= '<sheet name="'.$this->escapar($hoja['nombre'])."\" sheetId=\"{$numero}\" r:id=\"rId{$numero}\"/>";
            $vinculos .= "<Relationship Id=\"rId{$numero}\" Type=\"{$relaciones}/worksheet\" Target=\"worksheets/sheet{$numero}.xml\"/>";
            $partes["xl/worksheets/sheet{$numero}.xml"] = $cabecera.$this->xmlHoja($hoja['filas'], $hoja['anchos']);
        }

        $estilos = count($this->hojas) + 1;
        $vinculos .= "<Relationship Id=\"rId{$estilos}\" Type=\"{$relaciones}/styles\" Target=\"styles.xml\"/>";

        $partes['[Content_Types].xml'] = $cabecera.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            ."<Override PartName=\"/xl/workbook.xml\" ContentType=\"{$tipoHoja}.sheet.main+xml\"/>"
            ."<Override PartName=\"/xl/styles.xml\" ContentType=\"{$tipoHoja}.styles+xml\"/>"
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .$tipos.'</Types>';
        $partes['_rels/.rels'] = $cabecera.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            ."<Relationship Id=\"rId1\" Type=\"{$relaciones}/officeDocument\" Target=\"xl/workbook.xml\"/>"
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>';
        $partes['docProps/core.xml'] = $cabecera.'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
            .' xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$this->escapar($titulo).'</dc:title><dc:creator>'.$this->escapar($autor).'</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.gmdate('Y-m-d\TH:i:s\Z', now()->getTimestamp()).'</dcterms:created>'
            .'</cp:coreProperties>';
        $partes['xl/workbook.xml'] = $cabecera.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            ." xmlns:r=\"{$relaciones}\"><sheets>{$hojas}</sheets></workbook>";
        $partes['xl/_rels/workbook.xml.rels'] = $cabecera
            ."<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">{$vinculos}</Relationships>";
        $partes['xl/styles.xml'] = $cabecera.$this->xmlEstilos();

        return $this->comprimir($partes);
    }

    /**
     * @param  list<list<mixed>>  $filas
     * @param  list<int>  $anchos
     */
    protected function xmlHoja(array $filas, array $anchos): string
    {
        $columnas = '';

        foreach ($anchos as $indice => $ancho) {
            $numero = $indice + 1;
            $columnas .= "<col min=\"{$numero}\" max=\"{$numero}\" width=\"{$ancho}\" customWidth=\"1\"/>";
        }

        $datos = '';

        foreach ($filas as $indiceFila => $fila) {
            $numeroFila = $indiceFila + 1;
            $celdas = '';

            foreach ($fila as $indiceColumna => $celda) {
                [$valor, $estilo] = is_array($celda) ? $celda : [$celda, self::TEXTO];
                $referencia = $this->columna($indiceColumna).$numeroFila;

                $celdas .= match (true) {
                    $valor === null => '',
                    is_int($valor), is_float($valor) => "<c r=\"{$referencia}\" s=\"{$estilo}\"><v>{$valor}</v></c>",
                    default => "<c r=\"{$referencia}\" s=\"{$estilo}\" t=\"inlineStr\"><is><t xml:space=\"preserve\">"
                        .$this->escapar((string) $valor).'</t></is></c>',
                };
            }

            $datos .= "<row r=\"{$numeroFila}\">{$celdas}</row>";
        }

        // Al imprimir, cada hoja se ajusta al ancho de una página A4.
        return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .($columnas === '' ? '' : "<cols>{$columnas}</cols>")
            ."<sheetData>{$datos}</sheetData>"
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="portrait" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';
    }

    protected function xmlEstilos(): string
    {
        $formato = fn (int $numero, int $fuente, int $relleno = 0, int $borde = 0, bool $derecha = false): string => "<xf numFmtId=\"{$numero}\" fontId=\"{$fuente}\" fillId=\"{$relleno}\" borderId=\"{$borde}\" xfId=\"0\""
            .($numero === 0 ? '' : ' applyNumberFormat="1"').($fuente === 0 ? '' : ' applyFont="1"')
            .($relleno === 0 ? '' : ' applyFill="1"').($borde === 0 ? '' : ' applyBorder="1"')
            .($derecha ? ' applyAlignment="1"><alignment horizontal="right"/></xf>' : '/>');

        // Formatos integrados: 3 = #,##0; 4 = #,##0.00; 10 = 0.00%.
        $formatos = [
            $formato(0, 0),
            $formato(0, 2),
            $formato(0, 1, 2, 1),
            $formato(3, 0),
            $formato(4, 0),
            $formato(10, 0),
            $formato(0, 1),
            $formato(3, 1, 0, 1),
            $formato(4, 1, 0, 1),
            $formato(10, 1, 0, 1),
            $formato(0, 1, 2, 1, derecha: true),
            $formato(0, 0, derecha: true),
        ];

        return '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="3">'
            .'<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFEEEEEE"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top style="thin"/><bottom/><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="'.count($formatos).'">'.implode('', $formatos).'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * Letra de columna a partir de su posición: 0 es A, 26 es AA.
     */
    protected function columna(int $indice): string
    {
        $letras = '';

        for ($numero = $indice; $numero >= 0; $numero = intdiv($numero, 26) - 1) {
            $letras = chr(65 + $numero % 26).$letras;
        }

        return $letras;
    }

    protected function escapar(string $texto): string
    {
        // Los caracteres de control no son XML válido.
        $limpio = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto) ?? '';

        return htmlspecialchars($limpio, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Arma el archivo ZIP: cada parte comprimida, el índice central y su cierre.
     *
     * @param  array<string, string>  $partes  Contenido indexado por ruta.
     */
    protected function comprimir(array $partes): string
    {
        $ahora = getdate(now()->getTimestamp());
        $hora = ($ahora['hours'] << 11) | ($ahora['minutes'] << 5) | intdiv($ahora['seconds'], 2);
        $fecha = (($ahora['year'] - 1980) << 9) | ($ahora['mon'] << 5) | $ahora['mday'];
        $cuerpo = '';
        $indice = '';

        foreach ($partes as $ruta => $contenido) {
            $comprimido = (string) gzdeflate($contenido);
            // Desde "método" hasta "largo del nombre" es igual en la cabecera y en el índice.
            $comun = pack('vvvVVVv', 8, $hora, $fecha, crc32($contenido), strlen($comprimido), strlen($contenido), strlen($ruta));
            $inicio = strlen($cuerpo);

            $cuerpo .= pack('Vvv', 0x04034B50, 20, 0x0800).$comun.pack('v', 0).$ruta.$comprimido;
            $indice .= pack('Vvvv', 0x02014B50, 20, 20, 0x0800).$comun.pack('vvvvVV', 0, 0, 0, 0, 0, $inicio).$ruta;
        }

        return $cuerpo.$indice.pack('VvvvvVVv', 0x06054B50, 0, 0, count($partes), count($partes), strlen($indice), strlen($cuerpo), 0);
    }
}
