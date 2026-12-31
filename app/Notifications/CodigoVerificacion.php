<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Envía el código del segundo factor. No se encola para que llegue sin depender de un worker.
 */
class CodigoVerificacion extends Notification
{
    public function __construct(public string $codigo, public int $minutos) {}

    /**
     * Obtiene los canales de entrega de la notificación.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Obtiene el correo con el código.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu código de verificación')
            ->line('Usa este código para completar tu inicio de sesión:')
            ->line("**{$this->codigo}**")
            ->line("Vence en {$this->minutos} minutos y solo puede usarse una vez.")
            ->line('Si no intentaste iniciar sesión, cambia tu contraseña.');
    }
}
