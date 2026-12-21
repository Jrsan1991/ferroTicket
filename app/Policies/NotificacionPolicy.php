<?php

namespace App\Policies;

use App\Models\Notificacion;
use App\Models\Usuario;

class NotificacionPolicy
{
    /**
     * Determinar si el usuario puede listar notificaciones.
     *
     * Cada usuario solo lista sus propias notificaciones.
     */
    public function viewAny(Usuario $usuario): bool
    {
        return true;
    }

    /**
     * Determinar si el usuario puede ver la notificación indicada.
     */
    public function view(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determinar si el usuario puede enviar notificaciones a otros usuarios.
     */
    public function create(Usuario $usuario): bool
    {
        return $usuario->tienePermiso('notificaciones.enviar');
    }

    /**
     * Determinar si el usuario puede marcar como leída la notificación indicada.
     */
    public function update(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determinar si el usuario puede eliminar la notificación indicada.
     */
    public function delete(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $this->esDestinatario($usuario, $notificacion);
    }

    /**
     * Determinar si el usuario es destinatario de la notificación.
     */
    protected function esDestinatario(Usuario $usuario, Notificacion $notificacion): bool
    {
        return $notificacion->id_usuario === $usuario->id_usuario;
    }
}
