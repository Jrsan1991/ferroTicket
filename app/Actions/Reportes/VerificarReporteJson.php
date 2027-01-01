<?php

namespace App\Actions\Reportes;

use stdClass;

/**
 * Comprueba un reporte exportado en JSON: que respete el esquema publicado, que su huella
 * coincida y que las filas sumen lo que dicen los totales.
 *
 * Interpreta solo las reglas que usa ese esquema: type, const, enum, pattern, minimum,
 * required, properties, items y $ref a $defs.
 */
class VerificarReporteJson
{
    /**
     * @return list<string> Los problemas encontrados; vacío si el archivo está íntegro.
     */
    public function __invoke(string $contenido): array
    {
        $documento = json_decode($contenido);

        if (! $documento instanceof stdClass) {
            return ['El archivo no es un objeto JSON válido.'];
        }

        $esquema = json_decode((string) file_get_contents(public_path(ReporteJson::ESQUEMA)), flags: JSON_THROW_ON_ERROR);
        $errores = $this->validar($documento, $esquema, $esquema, 'documento');

        // Sin la estructura completa no se pueden comprobar la huella ni las sumas.
        if ($errores !== []) {
            return $errores;
        }

        $sinIntegridad = clone $documento;
        unset($sinIntegridad->integridad);

        if (! hash_equals(ReporteJson::huella($sinIntegridad), $documento->integridad->huella)) {
            $errores[] = 'La huella no coincide: el archivo fue modificado o está dañado.';
        }

        return [...$errores, ...$this->sumas($documento->reporte)];
    }

    /**
     * @return list<string>
     */
    protected function validar(mixed $valor, stdClass $regla, stdClass $raiz, string $ruta): array
    {
        if (isset($regla->{'$ref'})) {
            $regla = $raiz->{'$defs'}->{basename($regla->{'$ref'})};
        }

        $tipo = match (true) {
            $valor === null => 'null',
            is_bool($valor) => 'boolean',
            is_int($valor) => 'integer',
            is_float($valor) => 'number',
            is_string($valor) => 'string',
            is_array($valor) => 'array',
            default => 'object',
        };
        $permitidos = (array) ($regla->type ?? []);

        if ($permitidos !== [] && ! in_array($tipo, $permitidos, true) && ! ($tipo === 'integer' && in_array('number', $permitidos, true))) {
            return ["{$ruta}: se esperaba ".implode(' o ', $permitidos)." y hay {$tipo}."];
        }

        if (property_exists($regla, 'const') && $valor !== $regla->const) {
            return ["{$ruta}: debe ser \"{$regla->const}\"."];
        }

        if (property_exists($regla, 'enum') && ! in_array($valor, $regla->enum, true)) {
            return ["{$ruta}: no es uno de los valores admitidos."];
        }

        if (isset($regla->pattern) && is_string($valor) && preg_match('~'.$regla->pattern.'~u', $valor) !== 1) {
            return ["{$ruta}: no tiene el formato esperado."];
        }

        if (isset($regla->minimum) && (is_int($valor) || is_float($valor)) && $valor < $regla->minimum) {
            return ["{$ruta}: no puede ser menor que {$regla->minimum}."];
        }

        $errores = [];

        if ($valor instanceof stdClass) {
            foreach ($regla->required ?? [] as $campo) {
                if (! property_exists($valor, $campo)) {
                    $errores[] = "{$ruta}: falta el campo \"{$campo}\".";
                }
            }

            foreach ((array) ($regla->properties ?? []) as $campo => $hija) {
                if (property_exists($valor, $campo)) {
                    array_push($errores, ...$this->validar($valor->{$campo}, $hija, $raiz, "{$ruta}.{$campo}"));
                }
            }
        }

        if (is_array($valor) && isset($regla->items)) {
            foreach ($valor as $indice => $elemento) {
                array_push($errores, ...$this->validar($elemento, $regla->items, $raiz, "{$ruta}[{$indice}]"));
            }
        }

        return $errores;
    }

    /**
     * Las órdenes no se suman: una misma orden puede aparecer en varios grupos.
     *
     * @return list<string>
     */
    protected function sumas(stdClass $reporte): array
    {
        $errores = [];
        $centavos = fn (mixed $valor): int => (int) round((float) $valor * 100);
        $comprobar = function (string $que, array $filas, string $campo, mixed $total) use (&$errores, $centavos): void {
            if (array_sum(array_map(fn (stdClass $fila): int => $centavos($fila->{$campo}), $filas)) !== $centavos($total)) {
                $errores[] = "Las filas de {$que} no suman el total de {$campo}.";
            }
        };

        foreach (['boletos', 'ingresos_brutos', 'devoluciones', 'ingreso_neto'] as $campo) {
            $comprobar('ventas', $reporte->ventas->filas, $campo, $reporte->ventas->totales->{$campo});

            if ($centavos($reporte->ventas->totales->{$campo}) !== $centavos($reporte->resumen->{$campo})) {
                $errores[] = "El resumen y los totales de ventas difieren en {$campo}.";
            }
        }

        foreach (['viajes', 'capacidad', 'boletos'] as $campo) {
            $comprobar('ocupación', $reporte->ocupacion->filas, $campo, $reporte->ocupacion->totales->{$campo});
        }

        $comprobar('procedencia', $reporte->procedencia->filas, 'boletos', $reporte->resumen->boletos);

        if ($centavos($reporte->resumen->ingresos_brutos) - $centavos($reporte->resumen->devoluciones) !== $centavos($reporte->resumen->ingreso_neto)) {
            $errores[] = 'El ingreso neto no es el bruto menos las devoluciones.';
        }

        if ($reporte->cuadre->cuadra !== ($reporte->cuadre->diferencias === [])) {
            $errores[] = 'El resultado del cuadre no corresponde con sus diferencias.';
        }

        return $errores;
    }
}
