<?php

namespace App\Actions\Pagos;

use App\Models\Reembolso;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Autoriza o rechaza una devolución. La de un cobro en línea se pide a la pasarela; la de
 * caja se entrega a mano y queda anotada con su comprobante.
 */
class ProcesarReembolso
{
    public function __construct(protected Pasarela $pasarela) {}

    /**
     * @throws ValidationException
     */
    public function __invoke(
        Reembolso $reembolso,
        Usuario $autoriza,
        bool $aprobar,
        ?string $referencia = null,
        ?string $observacion = null,
    ): Reembolso {
        return DB::transaction(function () use ($reembolso, $autoriza, $aprobar, $referencia, $observacion): Reembolso {
            $reembolso = Reembolso::with(['transaccion', 'reserva'])
                ->whereKey($reembolso->id_reembolso)
                ->lockForUpdate()
                ->firstOrFail();

            if ($reembolso->estado !== Reembolso::PENDIENTE) {
                throw ValidationException::withMessages(['reembolso' => 'Esta devolución ya fue resuelta.']);
            }

            if ($aprobar && $reembolso->transaccion !== null) {
                if (! $this->pasarela->disponible()) {
                    throw ValidationException::withMessages(['reembolso' => 'La pasarela no está disponible para devolver el cobro.']);
                }

                $referencia = $this->pasarela->reembolsar($reembolso->transaccion, $reembolso->monto);
            } elseif ($aprobar && blank($referencia)) {
                throw ValidationException::withMessages(['referencia' => 'Indica el comprobante con el que devolviste el dinero.']);
            }

            $reembolso->update([
                'estado' => $aprobar ? Reembolso::PROCESADO : Reembolso::RECHAZADO,
                'referencia' => $referencia,
                'observacion' => $observacion,
                'resuelto_por' => $autoriza->id_usuario,
                'resuelto_en' => now(),
            ]);

            $reembolso->reserva->notificarTitular(
                $aprobar ? 'Devolución realizada' : 'Devolución rechazada',
                $aprobar
                    ? "Devolvimos USD {$reembolso->monto} de la orden {$reembolso->reserva->codigo_reserva}."
                    : "La devolución de la orden {$reembolso->reserva->codigo_reserva} no fue aprobada. Acércate a la taquilla.",
            );

            return $reembolso;
        });
    }
}
