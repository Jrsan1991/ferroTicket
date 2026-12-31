<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequiereSegundoFactor
{
    /**
     * Clave de sesión con el identificador del usuario que ya superó el segundo factor.
     */
    public const CLAVE_SESION = 'mfa_verificado';

    /**
     * Bloquea la aplicación a los perfiles administrativos hasta que confirmen el segundo factor.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario?->requiereSegundoFactor()
            || $request->session()->get(self::CLAVE_SESION) === $usuario->id_usuario
            || $request->routeIs('segundo-factor.*', 'logout')) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 403, 'Confirma el segundo factor para continuar.');

        return redirect()->guest(route('segundo-factor.show'));
    }
}
