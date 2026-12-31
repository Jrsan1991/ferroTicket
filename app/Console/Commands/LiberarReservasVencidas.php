<?php

namespace App\Console\Commands;

use App\Actions\Reservas\LiberarVencidas;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reservas:liberar-vencidas')]
#[Description('Libera los asientos retenidos y las reservas cuyo plazo de pago venció')]
class LiberarReservasVencidas extends Command
{
    /**
     * Ejecuta el comando.
     */
    public function handle(LiberarVencidas $liberar): int
    {
        ['reservas' => $reservas, 'retenciones' => $retenciones] = $liberar();

        $this->info("Reservas vencidas canceladas: {$reservas}. Retenciones borradas: {$retenciones}.");

        return self::SUCCESS;
    }
}
