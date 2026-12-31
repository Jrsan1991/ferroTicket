<?php

namespace App\Actions\Pagos;

use App\Exceptions\NotificacionNoValida;
use App\Models\TransaccionPago;
use Illuminate\Http\Request;

/**
 * La pasarela de pagos. La tarjeta se escribe siempre en sus páginas, nunca en las nuestras.
 */
interface Pasarela
{
    public function nombre(): string;

    /**
     * Si está configurada y puede cobrar.
     */
    public function disponible(): bool;

    /**
     * Página de la pasarela donde se completa el cobro.
     */
    public function urlDePago(TransaccionPago $transaccion): string;

    /**
     * Comprueba la firma de una notificación y devuelve su contenido.
     *
     * @return array{referencia: string, estado: string, monto: string, token_autorizacion: string|null, mensaje: string|null}
     *
     * @throws NotificacionNoValida
     */
    public function leerNotificacion(Request $request): array;

    /**
     * Devuelve dinero a la tarjeta y entrega la referencia de la devolución.
     */
    public function reembolsar(TransaccionPago $transaccion, string $monto): string;
}
