<?php

namespace App\Actions\Reservas;

use App\Models\Pasajero;
use App\Models\Tarifa;
use App\Models\Viaje;
use App\Rules\DocumentoIdentidad;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Qué se pide de cada pasajero y cuándo puede acogerse a una categoría con descuento.
 *
 * Lo comparten la compra web, la reserva desde la cuenta, la taquilla y la edición.
 */
class DatosDeCompra
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function reglasPasajeros(int $maximo): array
    {
        return [
            'pasajeros' => ['required', 'array', 'list', 'min:1', "max:{$maximo}"],
            'pasajeros.*.tipo_documento' => ['nullable', Rule::in(Pasajero::TIPOS_DOCUMENTO)],
            'pasajeros.*.identificacion' => ['bail', 'required', 'string', 'max:20', 'distinct:ignore_case', new DocumentoIdentidad],
            'pasajeros.*.nombre' => ['required', 'string', 'max:60'],
            'pasajeros.*.apellido' => ['required', 'string', 'max:60'],
            'pasajeros.*.fecha_nacimiento' => ['nullable', 'date', 'before:today'],
            'pasajeros.*.tipo_pasajero' => ['required', Rule::in(Tarifa::TIPOS_PASAJERO)],
            'pasajeros.*.respaldo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }

    /**
     * Reglas para corregir los pasajeros que ya están en una orden.
     *
     * @return array<string, array<int, mixed>>
     */
    public function reglasEdicion(int $maximo): array
    {
        return [
            ...$this->reglasPasajeros($maximo),
            'pasajeros.*.id_pasajero' => ['required', 'integer', 'distinct'],
        ];
    }

    /**
     * Comprueba que cada pasajero pueda usar su categoría en la fecha del viaje.
     *
     * Las categorías por edad se deciden con la fecha de nacimiento; las demás exigen el
     * documento que las respalda, salvo en la taquilla, donde se revisa en persona.
     *
     * @param  array<int, array{tipo_pasajero: string, fecha_nacimiento?: string|null, respaldo?: mixed}>  $pasajeros
     * @param  array<int, int>  $conRespaldo  Posiciones que ya tienen un documento guardado.
     *
     * @throws ValidationException
     */
    public function comprobarElegibilidad(Viaje $viaje, array $pasajeros, bool $exigirRespaldo = true, array $conRespaldo = []): void
    {
        $dia = CarbonImmutable::parse(
            $viaje->fecha_hora_salida->copy()->setTimezone(config('ferrocarril.zona_horaria'))->toDateString(),
        );
        $errores = [];

        foreach ($pasajeros as $indice => $pasajero) {
            $tipo = $pasajero['tipo_pasajero'];
            $nacimiento = empty($pasajero['fecha_nacimiento']) ? null : CarbonImmutable::parse($pasajero['fecha_nacimiento'])->startOfDay();

            if (in_array($tipo, ['Nino', 'Tercera edad'], true) && $nacimiento === null) {
                $errores["pasajeros.{$indice}.fecha_nacimiento"] = 'Indica la fecha de nacimiento para aplicar el descuento por edad.';

                continue;
            }

            if ($tipo === 'Nino' && $nacimiento->addYears((int) config('ferrocarril.edad_maxima_nino') + 1)->lte($dia)) {
                $errores["pasajeros.{$indice}.tipo_pasajero"] = 'La tarifa de niño aplica hasta los '.config('ferrocarril.edad_maxima_nino').' años cumplidos a la fecha del viaje.';
            }

            if ($tipo === 'Tercera edad' && $nacimiento->addYears((int) config('ferrocarril.edad_minima_tercera_edad'))->gt($dia)) {
                $errores["pasajeros.{$indice}.tipo_pasajero"] = 'La tarifa de tercera edad aplica desde los '.config('ferrocarril.edad_minima_tercera_edad').' años cumplidos a la fecha del viaje.';
            }

            if ($exigirRespaldo
                && in_array($tipo, config('ferrocarril.categorias_con_respaldo'), true)
                && empty($pasajero['respaldo'])
                && ! in_array($indice, $conRespaldo, true)) {
                $errores["pasajeros.{$indice}.respaldo"] = 'Adjunta el documento que respalda este descuento (JPG, PNG o PDF).';
            }
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
