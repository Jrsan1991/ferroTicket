<?php

namespace App\Console\Commands;

use App\Actions\Avisos\DespacharAvisos;
use App\Models\NotificacionEnviada;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('avisos:reintentar')]
#[Description('Envía los correos a pasajeros pendientes cuyo reintento ya toca')]
class ReintentarAvisos extends Command
{
    public function handle(DespacharAvisos $avisos): int
    {
        $pendientes = NotificacionEnviada::query()
            ->where('estado', NotificacionEnviada::PENDIENTE)
            ->where('proximo_intento_en', '<=', now())
            ->orderBy('id_envio')
            ->limit(100)
            ->get();

        $enviados = $pendientes->filter(fn (NotificacionEnviada $envio): bool => $avisos->enviar($envio))->count();

        $this->components->info("Avisos intentados: {$pendientes->count()}. Enviados: {$enviados}.");

        return self::SUCCESS;
    }
}
