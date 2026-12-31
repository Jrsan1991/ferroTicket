<?php

namespace App\Actions\Pagos;

use App\Exceptions\NotificacionNoValida;
use App\Models\TransaccionPago;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Entorno de pruebas propio: una página donde se aprueba o rechaza el cobro, sin tarjetas
 * ni dinero. Usa las mismas notificaciones firmadas que usaría una pasarela real y no
 * funciona en producción.
 */
class PasarelaSimulada implements Pasarela
{
    public const CABECERA_FIRMA = 'X-Firma';

    public const CABECERA_MARCA = 'X-Firma-Marca';

    public function nombre(): string
    {
        return 'simulada';
    }

    public function disponible(): bool
    {
        return config('pagos.pasarela') === $this->nombre() && ! app()->isProduction();
    }

    public function urlDePago(TransaccionPago $transaccion): string
    {
        return URL::temporarySignedRoute(
            'pasarela.show',
            $transaccion->expira_en->addDay(),
            ['transaccion' => $transaccion->referencia],
        );
    }

    /**
     * Cabeceras y cuerpo con los que la pasarela avisa el resultado.
     *
     * @return array{cuerpo: string, cabeceras: array<string, string>}
     */
    public function firmar(TransaccionPago $transaccion, string $estado, ?string $mensaje = null): array
    {
        $cuerpo = (string) json_encode([
            'referencia' => $transaccion->referencia,
            'estado' => $estado,
            'monto' => $transaccion->monto,
            'token_autorizacion' => $estado === TransaccionPago::APROBADA ? 'SIM-'.Str::upper((string) Str::ulid()) : null,
            'mensaje' => $mensaje,
        ]);
        $marca = (string) now()->getTimestamp();

        return [
            'cuerpo' => $cuerpo,
            'cabeceras' => [
                self::CABECERA_MARCA => $marca,
                self::CABECERA_FIRMA => $this->firma($marca, $cuerpo),
            ],
        ];
    }

    public function leerNotificacion(Request $request): array
    {
        if (! $this->disponible()) {
            throw new NotificacionNoValida('La pasarela no está activa.');
        }

        $cuerpo = $request->getContent();
        $marca = (string) $request->header(self::CABECERA_MARCA);

        if (! hash_equals($this->firma($marca, $cuerpo), (string) $request->header(self::CABECERA_FIRMA))) {
            throw new NotificacionNoValida('La firma no es válida.');
        }

        if (abs(now()->getTimestamp() - (int) $marca) > (int) config('pagos.tolerancia_segundos')) {
            throw new NotificacionNoValida('La notificación caducó.');
        }

        $datos = json_decode($cuerpo, true);
        $estados = [TransaccionPago::APROBADA, TransaccionPago::RECHAZADA, TransaccionPago::ABANDONADA];

        if (! is_array($datos)
            || ! is_string($datos['referencia'] ?? null)
            || ! in_array($datos['estado'] ?? null, $estados, true)
            || ! is_numeric($datos['monto'] ?? null)) {
            throw new NotificacionNoValida('El contenido no es válido.');
        }

        $autorizacion = $datos['token_autorizacion'] ?? null;

        // Sin autorización bancaria no hay cobro aprobado.
        if ($datos['estado'] === TransaccionPago::APROBADA && (! is_string($autorizacion) || $autorizacion === '')) {
            throw new NotificacionNoValida('Falta el código de autorización.');
        }

        return [
            'referencia' => $datos['referencia'],
            'estado' => $datos['estado'],
            'monto' => (string) $datos['monto'],
            'token_autorizacion' => is_string($autorizacion) ? mb_substr($autorizacion, 0, 80) : null,
            'mensaje' => is_string($datos['mensaje'] ?? null) ? mb_substr($datos['mensaje'], 0, 200) : null,
        ];
    }

    public function reembolsar(TransaccionPago $transaccion, string $monto): string
    {
        return 'SIM-DEV-'.Str::upper((string) Str::ulid());
    }

    protected function firma(string $marca, string $cuerpo): string
    {
        return hash_hmac('sha256', "{$marca}.{$cuerpo}", (string) (config('pagos.secreto') ?: config('app.key')));
    }
}
