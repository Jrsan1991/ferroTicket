<?php

namespace App\Policies;

use App\Models\Notificacion;
use App\Models\Usuario;

class NotificacionPolicy
{
    /**
     * Determine whether the user can list notifications.
     *
     * Every user only lists their own notifications.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determine whether the user can view the given notification.
     */
    public function view(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determine whether the user can send notifications to other users.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('notificaciones.enviar');
    }

    /**
     * Determine whether the user can mark the given notification as read.
     */
    public function update(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determine whether the user can delete the given notification.
     */
    public function delete(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determine whether the user receives the notification.
     */
    protected function esDestinatario(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $notificacion->id_usuario === $usuario->id_usuario;
    }
}
