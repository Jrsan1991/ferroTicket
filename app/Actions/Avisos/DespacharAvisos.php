<?php

namespace App\Actions\Avisos;

use App\Mail\AvisoTren;
use App\Models\Boleto;
use App\Models\FacturaElectronica;
use App\Models\IncidenciaOperativa;
use App\Models\NotificacionEnviada;
use App\Models\Reserva;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Despacha los correos a los pasajeros después de cada hecho y deja constancia del acuse.
 *
 * El envío ocurre después de responder. Si falla, el registro queda pendiente y
 * "avisos:reintentar" lo vuelve a intentar con esperas cada vez mayores.
 */
class DespacharAvisos
{
    /**
     * Boletos con su QR, al confirmarse la orden.
     */
    public function boletos(Reserva $reserva): void
    {
        $this->encolar('Boleto', "Tus boletos de la orden {$reserva->codigo_reserva}", $reserva);
    }

    /**
     * La factura, cuando el SRI la autoriza.
     */
    public function factura(FacturaElectronica $factura): void
    {
        $reserva = $factura->reserva;

        $this->encolar(
            'Factura',
            "Tu factura {$factura->numero()}",
            $reserva,
            destinatario: $factura->correo,
        );
    }

    /**
     * Un boleto que cambió de fecha (el nuevo) o que fue anulado.
     */
    public function cambio(Boleto $boleto, string $motivo): void
    {
        $this->encolar(
            'Cambio',
            $boleto->estado_boleto === 'Anulado' ? 'Tu boleto fue anulado' : 'Tu boleto cambió de fecha',
            $boleto->reserva,
            ['motivo' => $motivo],
            idBoleto: $boleto->id_boleto,
        );
    }

    /**
     * Una novedad que afecta el viaje de algunos boletos de la orden.
     *
     * @param  list<int>  $idsBoletos
     * @return bool Si la orden tiene un correo al que avisar.
     */
    public function alerta(Reserva $reserva, IncidenciaOperativa $incidencia, array $idsBoletos): bool
    {
        $asunto = match ($incidencia->tipo_contingencia) {
            'Cancelacion' => 'Tu viaje fue cancelado',
            'Retraso' => 'Tu viaje sale con retraso',
            default => 'Aviso sobre tu viaje',
        };

        return $this->encolar('Alerta', $asunto, $reserva, ['boletos' => $idsBoletos], idIncidencia: $incidencia->id_incidencia);
    }

    /**
     * Intenta un envío.
     *
     * @param  bool  $forzar  Lo envía ya, sin esperar su turno y aunque se hayan agotado los intentos.
     * @return bool Si el servidor de correo lo aceptó.
     */
    public function enviar(NotificacionEnviada $envio, bool $forzar = false): bool
    {
        // Se aparta antes de enviarlo para que dos procesos no lo manden a la vez.
        $apartado = NotificacionEnviada::whereKey($envio->id_envio)
            ->where('estado', '!=', NotificacionEnviada::ENVIADO)
            ->when(! $forzar, fn ($query) => $query
                ->where('estado', NotificacionEnviada::PENDIENTE)
                ->where('proximo_intento_en', '<=', now()))
            ->update(['proximo_intento_en' => now()->addMinutes(5)]);

        if ($apartado === 0) {
            return false;
        }

        $envio->refresh();

        try {
            $acuse = Mail::to($envio->destinatario)->send(new AvisoTren($envio));
        } catch (Throwable $excepcion) {
            $this->anotarFallo($envio, $excepcion);

            return false;
        }

        $envio->update([
            'estado' => NotificacionEnviada::ENVIADO,
            'intentos' => min($envio->intentos + 1, 255),
            'id_mensaje' => $acuse?->getMessageId(),
            'enviado_en' => now(),
            'proximo_intento_en' => null,
            'ultimo_error' => null,
        ]);

        return true;
    }

    protected function anotarFallo(NotificacionEnviada $envio, Throwable $excepcion): void
    {
        $intentos = min($envio->intentos + 1, 255);
        $agotado = $intentos >= (int) config('ferrocarril.max_intentos_avisos');

        $envio->update([
            'estado' => $agotado ? NotificacionEnviada::FALLIDO : NotificacionEnviada::PENDIENTE,
            'intentos' => $intentos,
            'ultimo_error' => mb_substr($excepcion->getMessage(), 0, 500),
            'proximo_intento_en' => $agotado ? null : now()->addMinutes(min(2 ** $intentos, 360)),
        ]);

        Log::warning('No se pudo enviar un aviso a un pasajero.', [
            'id_envio' => $envio->id_envio,
            'error' => $excepcion->getMessage(),
        ]);
    }

    /**
     * Registra el envío y lo despacha cuando la transacción en curso se confirme.
     * Sin correo de contacto, como en muchas ventas de taquilla, no hay nada que hacer.
     *
     * @param  array<string, mixed>|null  $datos
     */
    protected function encolar(
        string $tipo,
        string $asunto,
        Reserva $reserva,
        ?array $datos = null,
        ?string $destinatario = null,
        ?int $idBoleto = null,
        ?int $idIncidencia = null,
    ): bool {
        $destinatario = $destinatario ?: ($reserva->correo_contacto ?: $reserva->usuario?->email);

        if (blank($destinatario)) {
            return false;
        }

        $envio = NotificacionEnviada::create([
            'tipo' => $tipo,
            'destinatario' => $destinatario,
            'asunto' => "{$asunto} - Tren de la Libertad",
            'id_reserva' => $reserva->id_reserva,
            'id_boleto' => $idBoleto,
            'id_incidencia' => $idIncidencia,
            'datos' => $datos,
            'proximo_intento_en' => now(),
        ]);

        DB::afterCommit(fn () => defer(fn () => $this->enviar($envio)));

        return true;
    }
}
