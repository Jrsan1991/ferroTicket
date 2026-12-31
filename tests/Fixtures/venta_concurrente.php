<?php

/*
 * Proceso independiente de las pruebas de concurrencia: intenta vender un asiento.
 *
 * Uso: php venta_concurrente.php <Web|Taquilla> <id_viaje> <cedula> <carpeta> <id_operador> [id_asiento]
 *
 * Avisa que está listo, espera la señal de salida y escribe "vendido" o "rechazado".
 */

use App\Actions\Reservas\CrearOrden;
use App\Actions\Ventas\RegistrarVentaTaquilla;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $canal, $idViaje, $cedula, $carpeta, $idOperador] = $argv;
$asientos = isset($argv[6]) ? [(int) $argv[6]] : null;

$viaje = Viaje::findOrFail($idViaje);
$operador = Usuario::findOrFail($idOperador);
$pasajeros = [['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => $cedula, 'tipo_pasajero' => 'Adulto']];

touch("{$carpeta}/listo-{$cedula}");
$limite = microtime(true) + 30;

while (! file_exists("{$carpeta}/salida")) {
    if (microtime(true) > $limite) {
        exit(2);
    }

    usleep(1000);
    clearstatcache();
}

try {
    if ($canal === 'Taquilla') {
        app(RegistrarVentaTaquilla::class)($viaje, $pasajeros, ['metodo_pago' => 'Efectivo', 'caja' => 'Caja 1'], $operador, idsAsiento: $asientos);
    } else {
        app(CrearOrden::class)($viaje, $pasajeros, ['canal' => 'Web'], $asientos);
    }

    echo 'vendido';
} catch (ValidationException) {
    echo 'rechazado';
} catch (Throwable $excepcion) {
    fwrite(STDERR, $excepcion::class.': '.$excepcion->getMessage());
    exit(1);
}
