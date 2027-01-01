<?php

namespace App\Notifications;

use App\Models\AlertaSeguridad;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso inmediato a quienes atienden las alertas de seguridad.
 */
class AlertaDetectada extends Notification
{
    public function __construct(public AlertaSeguridad $alerta) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hora = $this->alerta->detectada_en->setTimezone(config('ferrocarril.zona_horaria'))->format('d/m/Y H:i');

        return (new MailMessage)
            ->subject("[Alerta {$this->alerta->severidad}] {$this->alerta->titulo} - Tren de la Libertad")
            ->line($this->alerta->descripcion)
            ->line("Severidad: {$this->alerta->severidad}. Detectada el {$hora} (hora de Ecuador).")
            ->action('Revisar la alerta', route('alertas.show', $this->alerta));
    }
}
