<?php

namespace App\Mail;

use App\Actions\Boletos\BoletoPdf;
use App\Actions\Boletos\CodigoQr;
use App\Actions\Boletos\FirmaBoleto;
use App\Actions\Facturacion\RidePdf;
use App\Models\Boleto;
use App\Models\FacturaElectronica;
use App\Models\IncidenciaOperativa;
use App\Models\NotificacionEnviada;
use App\Models\Reserva;
use App\Models\Tarifa;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Los correos al pasajero: boletos, factura, cambio y alerta de viaje. El contenido se
 * arma al enviar, así un reintento refleja el estado actual de los boletos.
 */
class AvisoTren extends Mailable
{
    public function __construct(public NotificacionEnviada $envio) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->envio->asunto);
    }

    public function content(): Content
    {
        $reserva = $this->reserva();

        return new Content(
            view: match ($this->envio->tipo) {
                'Boleto' => 'mail.tren.boleto',
                'Cambio' => 'mail.tren.cambio',
                'Factura' => 'mail.tren.factura',
                default => 'mail.tren.alerta',
            },
            with: [
                'titulo' => $this->envio->asunto,
                'nombre' => $reserva->nombreTitular(),
                'orden' => $reserva->codigo_reserva,
                'enlace' => $reserva->id_usuario === null ? $reserva->urlInvitado() : route('reservas.show', $reserva),
                ...match ($this->envio->tipo) {
                    'Boleto' => ['boletos' => $this->boletosConQr()->map($this->presentar(...))->all()],
                    'Cambio' => $this->datosDelCambio(),
                    'Factura' => ['factura' => $this->factura()],
                    default => $this->datosDeLaAlerta(),
                },
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if ($this->envio->tipo === 'Factura') {
            $factura = $this->factura();

            return [
                Attachment::fromData(fn (): string => app(RidePdf::class)($factura), "factura-{$factura->numero()}.pdf")
                    ->withMime('application/pdf'),
                Attachment::fromData(fn (): string => $factura->xml, "factura-{$factura->numero()}.xml")
                    ->withMime('application/xml'),
            ];
        }

        return $this->envio->tipo === 'Alerta' ? [] : array_values($this->boletosConQr()
            ->map(fn (Boleto $boleto): Attachment => Attachment::fromData(
                fn (): string => app(BoletoPdf::class)($boleto),
                "boleto-{$boleto->codigo_boleto}.pdf",
            )->withMime('application/pdf'))
            ->all());
    }

    protected function reserva(): Reserva
    {
        return $this->envio->reserva()->with(['usuario', 'viaje'])->firstOrFail();
    }

    protected function factura(): FacturaElectronica
    {
        return FacturaElectronica::with('reserva')->where('id_reserva', $this->envio->id_reserva)->firstOrFail();
    }

    /**
     * Los boletos que este correo entrega: los que todavía sirven para abordar.
     *
     * @return Collection<int, Boleto>
     */
    protected function boletosConQr(): Collection
    {
        return Boleto::with(['pasajero', 'asiento.vagon', 'reserva', 'viaje.ruta'])
            ->where('id_reserva', $this->envio->id_reserva)
            ->when($this->envio->tipo === 'Cambio', fn ($query) => $query->whereKey($this->envio->id_boleto ?? 0))
            ->where('estado_boleto', 'Emitido')
            ->orderBy('id_boleto')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    protected function datosDelCambio(): array
    {
        $boleto = Boleto::with(['pasajero', 'asiento.vagon', 'reserva', 'viaje.ruta'])->findOrFail($this->envio->id_boleto);

        return [
            'motivo' => $this->envio->datos['motivo'] ?? '',
            'anulado' => $boleto->estado_boleto !== 'Emitido',
            'boleto' => $this->presentar($boleto),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function datosDeLaAlerta(): array
    {
        $incidencia = IncidenciaOperativa::with('viaje.ruta')->findOrFail($this->envio->id_incidencia);

        return [
            'incidencia' => $incidencia,
            'salida' => $incidencia->viaje === null ? null : $this->fecha($incidencia->viaje->fecha_hora_salida),
            'pasajeros' => Boleto::with('pasajero')
                ->whereKey($this->envio->datos['boletos'] ?? [])
                ->orderBy('id_boleto')
                ->get()
                ->map(fn (Boleto $boleto): string => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido} ({$boleto->codigo_boleto})")
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentar(Boleto $boleto): array
    {
        $contenido = $boleto->estaVigente() ? FirmaBoleto::contenidoQr($boleto) : null;

        return [
            'pasajero' => "{$boleto->pasajero->nombre} {$boleto->pasajero->apellido}",
            'categoria' => Tarifa::etiquetaTipo($boleto->pasajero->tipo_pasajero),
            'ruta' => $boleto->viaje->ruta->nombre,
            'trayecto' => "{$boleto->viaje->ruta->estacion_origen} → {$boleto->viaje->ruta->estacion_destino}",
            'salida' => $this->fecha($boleto->viaje->fecha_hora_salida),
            'asiento' => $boleto->asiento === null ? null : "Vagón {$boleto->asiento->vagon->numero}, asiento {$boleto->asiento->numero}",
            'codigo' => $boleto->codigo_boleto,
            'qr' => $contenido === null ? null : CodigoQr::png($contenido),
        ];
    }

    protected function fecha(CarbonInterface $fecha): string
    {
        return $fecha->setTimezone(config('ferrocarril.zona_horaria'))
            ->locale('es')
            ->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm');
    }
}
