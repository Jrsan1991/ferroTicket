<?php

namespace App\Actions\Facturacion;

use App\Models\Reserva;
use App\Rules\DocumentoIdentidad;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Datos de quien recibe la factura: validación y valores propuestos.
 */
class DatosFiscales
{
    public const CONSUMIDOR_FINAL = 'ConsumidorFinal';

    public const IDENTIFICACION_CONSUMIDOR_FINAL = '9999999999999';

    /**
     * Reglas para el campo "fiscal" de un formulario.
     *
     * @param  string  $total  Importe de la venta: desde cierto monto se exige identificación.
     * @param  bool  $obligatorios  Falso cuando pueden omitirse, como en la taquilla.
     * @return array<string, array<int, mixed>>
     */
    public function reglas(?string $tipo, string $total, bool $obligatorios = true): array
    {
        $conDatos = $tipo !== null && $tipo !== self::CONSUMIDOR_FINAL;
        $requerido = $conDatos ? 'required' : 'nullable';

        return [
            'fiscal' => [$obligatorios ? 'required' : 'sometimes', 'array'],
            'fiscal.tipo_identificacion' => [
                $obligatorios ? 'required' : 'nullable',
                Rule::in(['Cedula', 'Ruc', 'Pasaporte', self::CONSUMIDOR_FINAL]),
                $this->reglaConsumidorFinal($total),
            ],
            'fiscal.identificacion' => [
                $requerido,
                'string',
                'max:20',
                ...match (true) {
                    ! $conDatos => [],
                    $tipo === 'Ruc' => [$this->reglaRuc()],
                    default => [new DocumentoIdentidad($tipo)],
                },
            ],
            'fiscal.razon_social' => [$requerido, 'string', 'max:300'],
            'fiscal.direccion' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * Si la venta puede facturarse sin identificar a quien compra.
     */
    public function admiteConsumidorFinal(string $total): bool
    {
        return (float) $total <= (float) config('facturacion.limite_consumidor_final');
    }

    /**
     * Columnas de la reserva con los datos ya validados.
     *
     * @param  array<string, mixed>  $fiscal
     * @return array<string, string|null>
     */
    public function atributos(array $fiscal): array
    {
        $consumidorFinal = $fiscal['tipo_identificacion'] === self::CONSUMIDOR_FINAL;

        return [
            'fiscal_tipo_identificacion' => $fiscal['tipo_identificacion'],
            'fiscal_identificacion' => $consumidorFinal ? self::IDENTIFICACION_CONSUMIDOR_FINAL : $fiscal['identificacion'],
            'fiscal_razon_social' => $consumidorFinal ? 'CONSUMIDOR FINAL' : $fiscal['razon_social'],
            'fiscal_direccion' => $fiscal['direccion'] ?? null,
        ];
    }

    /**
     * Lo que se propone facturar: lo ya indicado, consumidor final si el monto lo permite
     * o el titular de la orden con el documento del primer pasajero.
     *
     * @return array{tipo_identificacion: string, identificacion: string, razon_social: string, direccion: string}
     */
    public function propuestos(Reserva $reserva): array
    {
        if ($reserva->fiscal_tipo_identificacion !== null) {
            $consumidorFinal = $reserva->fiscal_tipo_identificacion === self::CONSUMIDOR_FINAL;

            return [
                'tipo_identificacion' => $reserva->fiscal_tipo_identificacion,
                'identificacion' => $consumidorFinal ? '' : (string) $reserva->fiscal_identificacion,
                'razon_social' => $consumidorFinal ? '' : (string) $reserva->fiscal_razon_social,
                'direccion' => (string) $reserva->fiscal_direccion,
            ];
        }

        if ($this->admiteConsumidorFinal($reserva->monto_total)) {
            return ['tipo_identificacion' => self::CONSUMIDOR_FINAL, 'identificacion' => '', 'razon_social' => '', 'direccion' => ''];
        }

        $pasajero = $reserva->pasajeros->first();

        return [
            'tipo_identificacion' => $pasajero->tipo_documento ?? 'Cedula',
            'identificacion' => $pasajero->identificacion ?? '',
            'razon_social' => $reserva->nombre_contacto
                ?? trim(($pasajero->nombre ?? '').' '.($pasajero->apellido ?? '')),
            'direccion' => '',
        ];
    }

    protected function reglaConsumidorFinal(string $total): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar) use ($total): void {
            if ($valor === self::CONSUMIDOR_FINAL && ! $this->admiteConsumidorFinal($total)) {
                $fallar('Las compras de más de USD '.config('facturacion.limite_consumidor_final').' deben facturarse con tu identificación.');
            }
        };
    }

    /**
     * Trece dígitos con provincia y establecimiento válidos. A las personas naturales se les
     * comprueba además la cédula; el SRI ya no garantiza un dígito verificador a las sociedades.
     */
    protected function reglaRuc(): Closure
    {
        return function (string $atributo, mixed $valor, Closure $fallar): void {
            $ruc = is_string($valor) ? $valor : '';
            $provincia = (int) substr($ruc, 0, 2);

            $valido = preg_match('/^\d{13}$/', $ruc) === 1
                && (($provincia >= 1 && $provincia <= 24) || $provincia === 30)
                && substr($ruc, 10) !== '000'
                && ((int) $ruc[2] >= 6 || DocumentoIdentidad::esCedulaValida(substr($ruc, 0, 10)));

            if (! $valido) {
                $fallar('El número de RUC no es válido.');
            }
        };
    }
}
