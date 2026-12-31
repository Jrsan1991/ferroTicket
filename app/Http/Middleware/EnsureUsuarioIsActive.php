<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUsuarioIsActive
{
    /**
     * Cierra la sesión de las cuentas desactivadas antes de que lleguen a cualquier ruta.
     *
     * Cubre las sesiones que ya estaban abiertas y las cookies "recordarme".
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null || $usuario->activo) {
            return $next($request);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json(['mensaje' => 'La cuenta está desactivada'], 403);
        }

        return to_route('login')->withErrors([
            'email' => 'Tu cuenta fue desactivada. Comunícate con un administrador.',
        ]);
    }
}
