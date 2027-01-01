<?php

namespace App\Http\Middleware;

use App\Actions\Auditoria\CatalogoEventos;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\BitacoraAuditoria;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Interceptor de auditoría (RF-09.1): deja constancia de toda petición que cambie datos, si
 * la operación no anotó ya la suya con más detalle, y de todo rechazo por falta de permiso.
 *
 * De lo enviado solo se guardan los nombres de los campos, nunca sus valores: la bitácora no
 * se puede borrar y no debe acumular contraseñas ni datos personales.
 */
class RegistrarOperacion
{
    public function __construct(protected DetectorAnomalias $detector) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        // La operación ya ocurrió: si anotarla falla, se informa sin estropear la respuesta.
        rescue(fn () => $this->anotar($request, $respuesta));

        return $respuesta;
    }

    protected function anotar(Request $request, Response $respuesta): void
    {
        $ruta = $request->route()?->getName();

        if ($ruta === null || $request->attributes->get(BitacoraAuditoria::PETICION_ANOTADA)) {
            return;
        }

        if ($respuesta->getStatusCode() === 403) {
            $this->registrar($request, 'Acceso denegado', $ruta, $respuesta->getStatusCode());
            $this->detector->accesoDenegado($request->user()?->id_usuario, $request->ip());

            return;
        }

        // Solo lo que cambia datos y llegó a hacerse: un formulario con errores no hizo nada.
        if ($request->isMethodSafe()
            || $request->isPrecognitive()
            || $respuesta->getStatusCode() >= 400
            || ($respuesta->exception ?? null) instanceof Throwable
            || CatalogoEventos::seRegistraAparte($ruta)) {
            return;
        }

        $this->registrar($request, CatalogoEventos::accionDeRuta($ruta), $ruta, $respuesta->getStatusCode());
    }

    protected function registrar(Request $request, string $accion, string $ruta, int $estado): void
    {
        $registro = collect($request->route()?->parameters() ?? [])->first(fn (mixed $valor): bool => $valor instanceof Model);
        $clave = $registro?->getKey();

        BitacoraAuditoria::registrarEvento(
            $accion,
            CatalogoEventos::entidadDeRuta($ruta),
            [
                'ruta' => $ruta,
                'metodo' => $request->method(),
                'estado' => $estado,
                'campos' => array_keys($request->except(['_token', '_method'])),
            ],
            idEntidad: is_int($clave) ? $clave : null,
        );
    }
}
