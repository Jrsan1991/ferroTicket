<?php

namespace App\Console\Commands;

use App\Actions\Reportes\EnviarReporteProgramado;
use App\Models\EjecucionReporte;
use App\Models\ReporteProgramado;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reportes:enviar')]
#[Description('Envía los reportes programados a los que les toca y reintenta los que fallaron')]
class EnviarReportesProgramados extends Command
{
    public function handle(EnviarReporteProgramado $enviar): int
    {
        $pendientes = ReporteProgramado::query()
            ->where('activo', true)
            ->where('proximo_envio_en', '<=', now())
            ->get();

        foreach ($pendientes as $programado) {
            $tocaba = $programado->proximo_envio_en;

            // Se avanza la fecha antes de enviar: si dos procesos coinciden, solo uno lo toma.
            $tomado = ReporteProgramado::query()
                ->whereKey($programado->id_programado)
                ->where('proximo_envio_en', $tocaba)
                ->update(['proximo_envio_en' => $programado->siguienteEnvio(now())]);

            if ($tomado === 1) {
                $enviar->despachar($programado, $tocaba);
            }
        }

        // Lo que quedó pendiente de un envío pausado espera a que se reanude.
        EjecucionReporte::query()
            ->where('estado', EjecucionReporte::PENDIENTE)
            ->where('proximo_intento_en', '<=', now())
            ->whereRelation('programado', 'activo', true)
            ->limit(20)
            ->get()
            ->each(function (EjecucionReporte $ejecucion) use ($enviar): void {
                $tomada = EjecucionReporte::query()
                    ->whereKey($ejecucion->id_ejecucion)
                    ->where('proximo_intento_en', $ejecucion->proximo_intento_en)
                    ->update(['proximo_intento_en' => now()->addMinutes(10)]);

                if ($tomada === 1) {
                    $enviar->intentar($ejecucion->refresh());
                }
            });

        return self::SUCCESS;
    }
}
