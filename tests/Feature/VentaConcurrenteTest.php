<?php

use App\Models\Boleto;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\Viaje;
use Database\Factories\PasajeroFactory;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/*
 * La web y la taquilla compiten desde procesos distintos, así que la base debe ser un
 * archivo real y no la base en memoria del resto de las pruebas.
 */
beforeEach(function () {
    $this->carpeta = storage_path('framework/testing/concurrencia-'.Str::random(8));
    File::makeDirectory($this->carpeta, recursive: true);
    $this->base = "{$this->carpeta}/inventario.sqlite";
    File::put($this->base, '');

    config(['database.connections.concurrencia' => [...config('database.connections.sqlite'), 'database' => $this->base]]);
    DB::setDefaultConnection('concurrencia');
    Artisan::call('migrate', ['--database' => 'concurrencia', '--force' => true]);
});

afterEach(function () {
    DB::purge('concurrencia');
    DB::setDefaultConnection('sqlite');
    File::deleteDirectory($this->carpeta);
});

/**
 * Lanza a la vez un comprador por canal indicado y devuelve cuántos lograron comprar.
 *
 * @param  array<int, string>  $canales
 * @return array{vendido: int, rechazado: int}
 */
function competir(Viaje $viaje, array $canales, ?int $idAsiento = null): array
{
    $carpeta = test()->carpeta;
    $operador = Usuario::factory()->create();
    $entorno = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => test()->base,
        'DB_URL' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
    ];

    $procesos = Process::pool(function (Pool $pool) use ($viaje, $canales, $idAsiento, $carpeta, $operador, $entorno) {
        foreach ($canales as $canal) {
            $pool->path(base_path())->env($entorno)->timeout(90)->command(array_values(array_filter([
                PHP_BINARY,
                base_path('tests/Fixtures/venta_concurrente.php'),
                $canal,
                (string) $viaje->id_viaje,
                PasajeroFactory::cedula(),
                $carpeta,
                (string) $operador->id_usuario,
                $idAsiento === null ? null : (string) $idAsiento,
            ], fn (?string $argumento) => $argumento !== null)));
        }
    })->start();

    // Todos esperan en la línea de salida para competir a la vez.
    $limite = microtime(true) + 60;

    while (count(glob("{$carpeta}/listo-*")) < count($canales) && microtime(true) < $limite) {
        usleep(5000);
    }

    File::put("{$carpeta}/salida", '');

    // Cualquier otra salida es un proceso que falló, por ejemplo por un bloqueo de la base.
    $resultados = $procesos->wait()->collect()->each(function (ProcessResult $resultado): void {
        $detalle = $resultado->output().$resultado->errorOutput();

        expect($resultado->successful())->toBeTrue($detalle)
            ->and(in_array(trim($resultado->output()), ['vendido', 'rechazado'], true))->toBeTrue($detalle);
    });

    $conteo = $resultados->countBy(fn (ProcessResult $resultado) => trim($resultado->output()));

    return ['vendido' => $conteo->get('vendido', 0), 'rechazado' => $conteo->get('rechazado', 0)];
}

it('never sells more seats than the train has when web and ticket office sell at once', function () {
    $viaje = viajeEnVenta(4);

    $resultado = competir($viaje, ['Web', 'Taquilla', 'Web', 'Taquilla', 'Web', 'Taquilla', 'Web', 'Taquilla']);

    expect($resultado)->toBe(['vendido' => 4, 'rechazado' => 4])
        ->and(Boleto::count())->toBe(4)
        ->and($viaje->asientos()->whereNotNull('id_boleto')->distinct()->count('id_boleto'))->toBe(4)
        ->and($viaje->fresh()->asientos_disponibles)->toBe(0)
        ->and(Venta::count())->toBe($viaje->asientos()->where('estado', 'Vendido')->count());
});

it('gives the same seat to only one of the buyers who ask for it at once', function () {
    $viaje = viajeEnVenta(10);
    [$asiento] = asientosLibres($viaje, 1);

    $resultado = competir($viaje, ['Web', 'Taquilla', 'Web', 'Taquilla', 'Web', 'Taquilla'], $asiento);

    expect($resultado)->toBe(['vendido' => 1, 'rechazado' => 5])
        ->and(Boleto::count())->toBe(1)
        ->and($viaje->fresh()->asientos_disponibles)->toBe(9);
});
