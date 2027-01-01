<?php

namespace App\Console\Commands;

use App\Actions\Reportes\VerificarReporteJson;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reportes:verificar {archivo : Ruta del reporte exportado en JSON}')]
#[Description('Comprueba la estructura, la huella y los totales de un reporte en JSON')]
class VerificarReporte extends Command
{
    public function handle(VerificarReporteJson $verificar): int
    {
        $archivo = (string) $this->argument('archivo');

        if (! is_file($archivo)) {
            $this->error("No existe el archivo {$archivo}.");

            return self::FAILURE;
        }

        $errores = $verificar((string) file_get_contents($archivo));

        if ($errores === []) {
            $this->info('El reporte está íntegro: estructura, huella y totales correctos.');

            return self::SUCCESS;
        }

        foreach ($errores as $error) {
            $this->error($error);
        }

        return self::FAILURE;
    }
}
