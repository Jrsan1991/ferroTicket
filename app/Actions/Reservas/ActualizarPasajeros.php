<?php

namespace App\Actions\Reservas;

use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Viaje;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Corrige los pasajeros de una orden antes de pagarla y recalcula sus importes.
 *
 * Los pasajeros que no llegan en la lista se quitan y sus asientos vuelven a la venta.
 */
class ActualizarPasajeros
{
    public function __construct(
        protected CalcularImportes $calcularImportes,
        protected DatosDeCompra $datosDeCompra,
    ) {}

    /**
     * @param  array<int, array{id_pasajero: int|string, nombre: string, apellido: string, identificacion: string, tipo_pasajero: string, tipo_documento?: string|null, fecha_nacimiento?: string|null, respaldo?: mixed}>  $pasajeros  Datos ya validados.
     * @param  bool  $exigirRespaldo  Falso cuando el personal revisa el documento en persona.
     *
     * @throws ValidationException
     */
    public function __invoke(Reserva $reserva, array $pasajeros, bool $exigirRespaldo = true): Reserva
    {
        $nuevos = [];
        $sustituidos = [];

        try {
            $reserva = DB::transaction(function () use ($reserva, $pasajeros, $exigirRespaldo, &$nuevos, &$sustituidos): Reserva {
                $reserva = Reserva::whereKey($reserva->id_reserva)->lockForUpdate()->firstOrFail();

                if (! $reserva->admiteCambios()) {
                    throw ValidationException::withMessages(['reserva' => 'Esta orden ya no admite cambios.']);
                }

                $viaje = Viaje::whereKey($reserva->id_viaje)->lockForUpdate()->firstOrFail();
                $actuales = $reserva->pasajeros()->with('boleto')->get()->keyBy('id_pasajero');
                $ids = array_map(intval(...), array_column($pasajeros, 'id_pasajero'));

                if (count($ids) !== count(array_unique($ids)) || array_diff($ids, $actuales->keys()->all()) !== []) {
                    throw ValidationException::withMessages(['pasajeros' => 'La lista de pasajeros no corresponde a esta orden.']);
                }

                $conRespaldo = array_keys(array_filter(
                    $pasajeros,
                    fn (array $datos): bool => $actuales[(int) $datos['id_pasajero']]->tiene_respaldo,
                ));

                $this->datosDeCompra->comprobarElegibilidad($viaje, $pasajeros, $exigirRespaldo, $conRespaldo);
                $importes = ($this->calcularImportes)($viaje, array_column($pasajeros, 'tipo_pasajero'));

                foreach ($actuales->except($ids) as $quitado) {
                    $sustituidos[] = $quitado->documento_respaldo;

                    if ($quitado->boleto !== null) {
                        $viaje->liberarAsientos([$quitado->boleto->id_boleto]);
                        $quitado->boleto->delete();
                    }

                    $quitado->delete();
                }

                // Identificaciones provisionales: permiten intercambiarlas sin chocar con el índice único.
                foreach ($ids as $id) {
                    Pasajero::whereKey($id)->update(['identificacion' => "~{$id}"]);
                }

                foreach ($pasajeros as $indice => $datos) {
                    $pasajero = $actuales[(int) $datos['id_pasajero']]->refresh();
                    $linea = $importes['lineas'][$indice];
                    $cambios = [
                        ...Arr::only($datos, ['nombre', 'apellido', 'identificacion', 'fecha_nacimiento', 'tipo_pasajero']),
                        'tipo_documento' => $datos['tipo_documento'] ?? 'Cedula',
                    ];

                    if (($datos['respaldo'] ?? null) instanceof UploadedFile) {
                        $ruta = $datos['respaldo']->store("respaldos/{$reserva->id_reserva}", Pasajero::DISCO_RESPALDOS) ?: null;
                        $nuevos[] = $ruta;
                        $sustituidos[] = $pasajero->documento_respaldo;
                        $cambios['documento_respaldo'] = $ruta;
                    } elseif (! in_array($datos['tipo_pasajero'], config('ferrocarril.categorias_con_respaldo'), true)) {
                        $sustituidos[] = $pasajero->documento_respaldo;
                        $cambios['documento_respaldo'] = null;
                    }

                    $pasajero->update($cambios);

                    $pasajero->boleto?->update([
                        'id_tarifa' => $linea['id_tarifa'],
                        'precio' => $linea['precio'],
                        'porcentaje_descuento' => $linea['porcentaje'],
                    ]);
                }

                $cantidad = count($pasajeros);

                $reserva->update([
                    ...Arr::except($importes, 'lineas'),
                    'cantidad_pasajeros' => $cantidad,
                    'tipo_orden' => $cantidad > 1 ? 'Grupal' : 'Individual',
                ]);

                return $reserva;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Pasajero::DISCO_RESPALDOS)->delete(array_filter($nuevos));

            throw $excepcion;
        }

        Storage::disk(Pasajero::DISCO_RESPALDOS)->delete(array_filter($sustituidos));

        return $reserva;
    }
}
