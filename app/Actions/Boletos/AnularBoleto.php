<?php

namespace App\Actions\Boletos;

use App\Actions\Avisos\DespacharAvisos;
use App\Models\Boleto;
use App\Models\CambioBoleto;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;

/**
 * Anula un boleto: invalida su QR, libera el asiento, anota el motivo y avisa al titular.
 */
class AnularBoleto
{
    public function __construct(protected DespacharAvisos $avisos) {}

    public function __invoke(Boleto $boleto, string $motivo, Usuario $operador): void
    {
        DB::transaction(function () use ($boleto, $motivo, $operador): void {
            $emitido = $boleto->estado_boleto === 'Emitido';

            // Antes de anular, para que el historial conserve su estado y su asiento.
            CambioBoleto::registrar($boleto, CambioBoleto::ANULACION, $motivo, $operador->id_usuario);
            $boleto->anular();

            // Uno sin pagar nunca se entregó: no hay a quién avisar.
            if ($emitido) {
                $this->avisos->cambio($boleto, $motivo);
            }
        });
    }
}
