<?php

namespace App\Actions\Pagos;

use App\Actions\Facturacion\DatosFiscales;
use App\Models\Boleto;
use App\Models\FacturaElectronica;
use App\Models\Reembolso;
use App\Models\Reserva;

/**
 * Lo que la página de una orden necesita saber después de crearla: cómo pagarla, qué pasó
 * si venció, y sus boletos, factura y devoluciones.
 */
class EstadoDeCompra
{
    public function __construct(
        protected IniciarCobro $iniciarCobro,
        protected DatosFiscales $datosFiscales,
        protected Pasarela $pasarela,
    ) {}

    /**
     * @param  bool  $invitado  Los enlaces de un invitado van firmados.
     * @param  bool  $puedePagar  Solo quien compró paga en línea.
     * @param  bool  $verBoletos  Si quien mira puede abrir los boletos.
     * @param  bool  $verFactura  Si quien mira puede descargar la factura.
     * @return array<string, mixed>
     */
    public function __invoke(
        Reserva $reserva,
        bool $invitado,
        bool $puedePagar = true,
        bool $verBoletos = true,
        bool $verFactura = true,
    ): array {
        $reserva->loadMissing(['viaje.ruta', 'pasajeros', 'boletos.pasajero', 'boletos.asiento.vagon', 'boletos.viaje', 'factura', 'reembolsos']);

        return [
            'cobro' => $puedePagar && $reserva->estaPendiente() ? $this->cobro($reserva, $invitado) : null,
            'cancelacion' => $reserva->estado_reserva !== 'Cancelada' ? null : [
                'motivo' => $reserva->motivo_cancelacion,
                'url_nueva_seleccion' => $reserva->viaje->aceptaReservas()
                    ? route('compra.show', $reserva->viaje)
                    : route('home'),
            ],
            'boletos' => $reserva->boletos
                // Uno anulado antes de pagarse nunca se emitió, y de uno reprogramado vale su reemplazo.
                ->reject(fn (Boleto $boleto): bool => in_array($boleto->estado_boleto, ['Pendiente', 'Reprogramado'], true)
                    || ($boleto->estado_boleto === 'Anulado' && $boleto->firma === null))
                ->sortBy('id_boleto')
                ->map(fn (Boleto $boleto): array => [
                    'id_boleto' => $boleto->id_boleto,
                    'codigo_boleto' => $boleto->codigo_boleto,
                    'estado_boleto' => $boleto->estado_boleto,
                    'pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
                    'vagon' => $boleto->asiento?->vagon?->numero,
                    'asiento' => $boleto->asiento?->numero,
                    // Solo se indica cuando cambió de fecha y ya no es la salida de la orden.
                    'nueva_salida' => $boleto->id_viaje === $reserva->id_viaje
                        ? null
                        : $boleto->viaje->fecha_hora_salida->toIso8601String(),
                    'url_digital' => ! $verBoletos ? null : ($invitado
                        ? $reserva->urlInvitado('ordenes.boletos.show', ['boleto' => $boleto->uuid])
                        : route('boletos.digital', $boleto)),
                    'url_pdf' => ! $verBoletos ? null : ($invitado
                        ? $reserva->urlInvitado('ordenes.boletos.pdf', ['boleto' => $boleto->uuid])
                        : route('boletos.pdf', $boleto)),
                ])
                ->values()
                ->all(),
            'factura' => $reserva->factura === null ? null : $this->factura($reserva, $reserva->factura, $invitado, $verFactura),
            'reembolsos' => $reserva->reembolsos
                ->sortBy('id_reembolso')
                ->map(fn (Reembolso $reembolso): array => [
                    'id_reembolso' => $reembolso->id_reembolso,
                    'monto' => $reembolso->monto,
                    'estado' => $reembolso->estado,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function cobro(Reserva $reserva, bool $invitado): array
    {
        $enCurso = $reserva->transacciones()->enCurso()->latest('id_transaccion')->first();

        return [
            'motivo' => $this->iniciarCobro->motivoDeRechazo($reserva),
            'monto' => number_format($reserva->saldoPendiente(), 2, '.', ''),
            'url_iniciar' => $invitado ? $reserva->urlInvitado('ordenes.cobro') : route('reservas.cobro', $reserva),
            'url_continuar' => $enCurso === null ? null : $this->pasarela->urlDePago($enCurso),
            'fiscal' => $this->datosFiscales->propuestos($reserva),
            'admite_consumidor_final' => $this->datosFiscales->admiteConsumidorFinal($reserva->monto_total),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function factura(Reserva $reserva, FacturaElectronica $factura, bool $invitado, bool $verFactura): array
    {
        $descargable = $verFactura && $factura->estado === FacturaElectronica::AUTORIZADA;
        $url = fn (string $formato): ?string => ! $descargable ? null : ($invitado
            ? $reserva->urlInvitado('ordenes.factura', ['formato' => $formato])
            : route('reservas.factura', [$reserva, $formato]));

        return [
            'numero' => $factura->numero(),
            'estado' => $factura->estado,
            'clave_acceso' => $factura->clave_acceso,
            'simulada' => $factura->simulada,
            'url_xml' => $url('xml'),
            'url_ride' => $url('ride'),
        ];
    }
}
