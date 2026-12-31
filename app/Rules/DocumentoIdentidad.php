<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Valida el número de identificación según el tipo de documento que lo acompaña.
 *
 * La cédula ecuatoriana se comprueba con su dígito verificador (módulo 10) y el
 * pasaporte solo por su formato, porque cada país emite el suyo.
 */
class DocumentoIdentidad implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    protected array $datos = [];

    /**
     * @param  string|null  $tipo  Tipo ya conocido; si es null se lee del campo hermano "tipo_documento".
     */
    public function __construct(protected ?string $tipo = null) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->datos = $data;

        return $this;
    }

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $numero = is_string($value) ? $value : '';
        $campoTipo = preg_replace('/[^.]+$/', 'tipo_documento', $attribute);
        $tipo = $this->tipo ?? Arr::get($this->datos, (string) $campoTipo);

        if ($tipo === 'Pasaporte') {
            if (preg_match('/^[A-Za-z0-9]{5,20}$/', $numero) !== 1) {
                $fail('El pasaporte debe tener entre 5 y 20 letras o números, sin espacios.');
            }

            return;
        }

        if (! self::esCedulaValida($numero)) {
            $fail('El número de cédula no es válido.');
        }
    }

    /**
     * Comprueba los diez dígitos, la provincia y el dígito verificador de una cédula.
     */
    public static function esCedulaValida(string $cedula): bool
    {
        if (preg_match('/^\d{10}$/', $cedula) !== 1) {
            return false;
        }

        $provincia = (int) substr($cedula, 0, 2);

        if (($provincia < 1 || $provincia > 24) && $provincia !== 30) {
            return false;
        }

        return (int) $cedula[2] < 6 && (int) $cedula[9] === self::digitoVerificador($cedula);
    }

    /**
     * Calcula el décimo dígito a partir de los nueve primeros.
     */
    public static function digitoVerificador(string $cedula): int
    {
        $suma = 0;

        for ($i = 0; $i < 9; $i++) {
            $producto = (int) $cedula[$i] * ($i % 2 === 0 ? 2 : 1);
            $suma += $producto > 9 ? $producto - 9 : $producto;
        }

        return (10 - $suma % 10) % 10;
    }
}
