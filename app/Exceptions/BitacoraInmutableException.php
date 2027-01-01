<?php

namespace App\Exceptions;

use App\Actions\Auditoria\SelloBitacora;
use App\Actions\Seguridad\DetectorAnomalias;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/**
 * Alguien intentó cambiar o borrar un registro de la bitácora. Se deniega y se deja constancia.
 *
 * La constancia se escribe al informar la excepción, cuando la transacción que lo intentó ya
 * se ha deshecho: así no se pierde con ella.
 */
class BitacoraInmutableException extends RuntimeException
{
    public function __construct(public readonly string $intento, public readonly ?int $idRegistro = null)
    {
        parent::__construct(SelloBitacora::AVISO_INMUTABLE.": no se puede {$intento} un registro.");
    }

    public function report(): void
    {
        app(DetectorAnomalias::class)->bitacoraAlterada("Se intentó {$this->intento} un registro.", $this->idRegistro);
    }

    public function render(Request $request): JsonResponse|Response
    {
        return $request->expectsJson()
            ? response()->json(['mensaje' => $this->getMessage()], 403)
            : response($this->getMessage(), 403);
    }
}
