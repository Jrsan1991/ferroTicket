<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso por correo a quien compró sin cuenta. No se encola para que llegue sin depender de un worker.
 */
class AvisoOrden extends Notification
{
    /**
     * @param  list<string>  $lineas
     */
    public function __construct(public string $titulo, public array $lineas, public string $enlace) {}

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
     * Obtiene el correo con el enlace a la orden.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $correo = (new MailMessage)->subject("{$this->titulo} - Tren de la Libertad");

        foreach ($this->lineas as $linea) {
            $correo->line($linea);
        }

        return $correo
            ->action('Ver mi orden', $this->enlace)
            ->line('Cualquiera con este enlace puede ver y cambiar la orden: no lo compartas.');
    }
}
