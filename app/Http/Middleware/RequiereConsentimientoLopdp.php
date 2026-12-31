<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class RequiereConsentimientoLopdp
{
    /**
     * Rechaza las operaciones de compra a quien no ha aceptado la política de datos vigente.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->haAceptadoPolitica()) {
            return $next($request);
        }

        $mensaje = 'Debes aceptar la política de protección de datos personales para continuar.';

        abort_if($request->expectsJson(), 403, $mensaje);

        Inertia::flash('toast', ['type' => 'error', 'message' => $mensaje]);

        return redirect()->route('dashboard');
    }
}
