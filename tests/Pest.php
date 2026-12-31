<?php

use App\Models\Tarifa;
use App\Models\Viaje;
use Database\Factories\PasajeroFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Caso de prueba
|--------------------------------------------------------------------------
|
| La clausura que proporcionas a tus funciones de prueba siempre está vinculada a una clase
| específica de caso de prueba de PHPUnit. Por defecto, esa clase es "PHPUnit\Framework\TestCase".
| Por supuesto, puedes cambiarla usando la función "pest()" para vincular diferentes clases o traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectativas
|--------------------------------------------------------------------------
|
| Al escribir pruebas, a menudo necesitas verificar que los valores cumplan ciertas condiciones.
| La función "expect()" te da acceso a un conjunto de métodos de expectativas que puedes usar
| para realizar distintas aserciones. Por supuesto, puedes extender la API de expectativas en cualquier momento.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Funciones
|--------------------------------------------------------------------------
|
| Aunque Pest es muy potente de fábrica, es posible que tengas código de pruebas específico
| de tu proyecto que no quieras repetir en cada archivo. Aquí también puedes exponer funciones
| auxiliares globales para reducir la cantidad de líneas de código en tus archivos de prueba.
|
*/

/**
 * Un viaje a la venta, con tarifa de adulto de 10,00 en su ruta.
 *
 * @param  array<string, mixed>  $atributos
 */
function viajeEnVenta(int $capacidad = 10, array $atributos = []): Viaje
{
    $viaje = Viaje::factory()->create([
        'capacidad_total' => $capacidad,
        'asientos_disponibles' => $capacidad,
        // Relativa al reloj de la prueba, que puede estar adelantado o congelado.
        'fecha_hora_salida' => now()->addDays(3),
        'fecha_hora_llegada' => null,
        ...$atributos,
    ]);
    Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['precio' => 10]);

    return $viaje;
}

/**
 * Identificadores de los primeros asientos libres del viaje.
 *
 * @return array<int, int>
 */
function asientosLibres(Viaje $viaje, int $cantidad): array
{
    return $viaje->asientos()->where('estado', 'Libre')->orderBy('id_asiento')->limit($cantidad)->pluck('id_asiento')->all();
}

/**
 * Datos de formulario de un pasajero adulto con una cédula válida.
 *
 * @param  array<string, mixed>  $atributos
 * @return array<string, mixed>
 */
function datosPasajero(array $atributos = []): array
{
    return [
        'nombre' => 'Ana',
        'apellido' => 'Paz',
        'identificacion' => PasajeroFactory::cedula(),
        'tipo_pasajero' => 'Adulto',
        ...$atributos,
    ];
}
