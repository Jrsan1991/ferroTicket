<?php

namespace App\Actions\Reservas;

use App\Models\Boleto;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Viaje;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Crea una orden de compra con sus pasajeros, boletos y asientos en una sola operación.
 *
 * Es el único camino de venta: lo usan la web, la cuenta, las agencias y la taquilla,
 * así que todos descuentan del mismo inventario.
 */
class CrearOrden
{
    public function __construct(
        protected LiberarVencidas $liberarVencidas,
        protected CalcularImportes $calcularImportes,
    ) {}

    /**
     * @param  array<int, array<string, mixed>>  $pasajeros  Datos ya validados.
     * @param  array<string, mixed>  $orden  Titular, canal, contacto y consentimiento.
     * @param  array<int, int>|null  $idsAsiento  Asientos elegidos, en el orden de los pasajeros.
     * @param  string|null  $token  Retención propia del comprador.
     * @param  (Closure(Reserva): void)|null  $completar  Pasos que deben quedar en la misma transacción.
     *
     * @throws ValidationException
     */
    public function __invoke(
        Viaje $viaje,
        array $pasajeros,
        array $orden,
        ?array $idsAsiento = null,
        ?string $token = null,
        ?Closure $completar = null,
    ): Reserva {
        ($this->liberarVencidas)($viaje->id_viaje);

        $archivos = [];

        try {
            return DB::transaction(function () use ($viaje, $pasajeros, $orden, $idsAsiento, $token, $completar, &$archivos): Reserva {
                $viaje = Viaje::with('ruta')->whereKey($viaje->id_viaje)->lockForUpdate()->firstOrFail();
                $cantidad = count($pasajeros);
                $previa = SolicitudUnica::previa($orden['clave_idempotencia'] ?? null);

                if ($previa !== null) {
                    return $previa;
                }

                if (! $viaje->aceptaReservas()) {
                    throw ValidationException::withMessages(['id_viaje' => 'El viaje no admite reservas.']);
                }

                $libres = $viaje->cuposALaVenta($token);

                if ($libres < $cantidad) {
                    throw ValidationException::withMessages(['pasajeros' => $viaje->mensajeSinCupo($libres)]);
                }

                $importes = ($this->calcularImportes)($viaje, array_column($pasajeros, 'tipo_pasajero'));

                $reserva = Reserva::create([
                    ...$orden,
                    ...Arr::except($importes, 'lineas'),
                    'id_viaje' => $viaje->id_viaje,
                    'codigo_reserva' => Reserva::generarCodigo(),
                    'cantidad_pasajeros' => $cantidad,
                    'tipo_orden' => $cantidad > 1 ? 'Grupal' : 'Individual',
                    'estado_reserva' => 'Pendiente',
                    'fecha_expiracion' => now()->addMinutes(Reserva::MINUTOS_EXPIRACION),
                ]);

                $boletos = [];

                foreach ($pasajeros as $indice => $datos) {
                    $respaldo = $datos['respaldo'] ?? null;
                    $ruta = null;

                    if ($respaldo instanceof UploadedFile) {
                        $ruta = $respaldo->store("respaldos/{$reserva->id_reserva}", Pasajero::DISCO_RESPALDOS) ?: null;
                        $archivos[] = $ruta;
                    }

                    $pasajero = $reserva->pasajeros()->create([
                        ...Arr::only($datos, ['nombre', 'apellido', 'identificacion', 'fecha_nacimiento', 'tipo_pasajero']),
                        'tipo_documento' => $datos['tipo_documento'] ?? 'Cedula',
                        'documento_respaldo' => $ruta,
                    ]);

                    $linea = $importes['lineas'][$indice];

                    $boletos[] = $reserva->boletos()->create([
                        'id_pasajero' => $pasajero->id_pasajero,
                        'id_tarifa' => $linea['id_tarifa'],
                        'codigo_boleto' => Boleto::generarCodigo(),
                        'precio' => $linea['precio'],
                        'porcentaje_descuento' => $linea['porcentaje'],
                        'estado_boleto' => 'Pendiente',
                    ]);
                }

                $viaje->asignarAsientos($boletos, $idsAsiento, $token);

                if ($token !== null) {
                    ReservaTemporal::where('token', $token)->delete();
                }

                if ($completar !== null) {
                    $completar($reserva);
                }

                return $reserva;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Pasajero::DISCO_RESPALDOS)->delete(array_filter($archivos));

            throw $excepcion;
        }
    }
}
