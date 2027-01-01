<?php

namespace App\Console\Commands;

use App\Actions\Auditoria\VerificarCadena;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Models\BitacoraAuditoria;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('auditoria:verificar {--archivo= : Informe forense exportado, para comprobar que es el que generó el sistema}')]
#[Description('Comprueba la cadena de integridad de la bitácora y, si se rompe, abre una alerta crítica')]
class VerificarBitacora extends Command
{
    public function handle(VerificarCadena $verificar, DetectorAnomalias $detector): int
    {
        $cadena = $verificar();

        if ($cadena['falla'] !== null) {
            $detalle = "La cadena de integridad se rompe en el registro #{$cadena['falla']['id_bitacora']}. {$cadena['falla']['motivo']}";
            $this->error($detalle);
            $detector->bitacoraAlterada($detalle, $cadena['falla']['id_bitacora']);

            return self::FAILURE;
        }

        $this->info("Cadena íntegra: {$cadena['revisados']} registros. Último sello: {$cadena['sello']}");

        return $this->comprobarArchivo();
    }

    private function comprobarArchivo(): int
    {
        $archivo = $this->option('archivo');

        if ($archivo === null) {
            return self::SUCCESS;
        }

        if (! is_file($archivo)) {
            $this->error("No existe el archivo {$archivo}.");

            return self::FAILURE;
        }

        $huella = hash_file('sha256', $archivo);
        $exportacion = BitacoraAuditoria::query()
            ->where('entidad', 'InformeForense')
            ->where('valores_nuevos->huella', $huella)
            ->first();

        if ($exportacion === null) {
            $this->error('El archivo no coincide con ningún informe generado por el sistema: fue modificado o no es suyo.');

            return self::FAILURE;
        }

        $this->info("El archivo es el informe anotado en el registro #{$exportacion->id_bitacora}, generado el {$exportacion->created_at->setTimezone(config('ferrocarril.zona_horaria'))->format('d/m/Y H:i')}.");

        return self::SUCCESS;
    }
}
