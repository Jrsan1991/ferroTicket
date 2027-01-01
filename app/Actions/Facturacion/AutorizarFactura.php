<?php

namespace App\Actions\Facturacion;

use App\Actions\Avisos\DespacharAvisos;
use App\Exceptions\SriNoDisponible;
use App\Models\FacturaElectronica;

/**
 * Envía al SRI una factura pendiente. Si el SRI no responde, la deja programada para
 * reintentarla con esperas cada vez mayores.
 */
class AutorizarFactura
{
    public function __construct(protected ServicioSri $servicio) {}

    /**
     * @param  bool  $forzar  Envía ya, sin esperar al siguiente reintento programado.
     */
    public function __invoke(FacturaElectronica $factura, bool $forzar = false): FacturaElectronica
    {
        // Se aparta antes de enviarla para que dos procesos no la manden a la vez.
        $apartada = FacturaElectronica::whereKey($factura->id_factura)
            ->where('estado', FacturaElectronica::PENDIENTE)
            ->when(! $forzar, fn ($query) => $query->where('proximo_intento_en', '<=', now()))
            ->update(['proximo_intento_en' => now()->addMinutes(5)]);

        $factura->refresh();

        if ($apartada === 0) {
            return $factura;
        }

        try {
            $respuesta = $this->servicio->autorizar($factura);
        } catch (SriNoDisponible $excepcion) {
            $intentos = min($factura->intentos + 1, 255);

            $factura->update([
                'intentos' => $intentos,
                'mensaje' => mb_substr($excepcion->getMessage(), 0, 500),
                // Sin más reintentos automáticos queda para reenviarla a mano.
                'proximo_intento_en' => $intentos >= (int) config('facturacion.max_intentos')
                    ? null
                    : now()->addMinutes(min(2 ** $intentos, 360)),
            ]);

            return $factura;
        }

        $factura->update([
            'estado' => $respuesta['autorizada'] ? FacturaElectronica::AUTORIZADA : FacturaElectronica::RECHAZADA,
            'simulada' => $respuesta['simulada'],
            'intentos' => min($factura->intentos + 1, 255),
            'numero_autorizacion' => $respuesta['numero'],
            'autorizada_en' => $respuesta['autorizada'] ? now() : null,
            'mensaje' => $respuesta['mensaje'],
            'proximo_intento_en' => null,
        ]);

        if ($respuesta['autorizada']) {
            app(DespacharAvisos::class)->factura($factura);
        }

        return $factura;
    }
}
