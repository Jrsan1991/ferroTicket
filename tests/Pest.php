<?php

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

function something()
{
    // ..
}
