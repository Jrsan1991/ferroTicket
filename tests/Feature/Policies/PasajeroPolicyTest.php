<?php

use App\Models\Pasajero;
use App\Models\Usuario;

it('lets the reservation owner view and correct their passengers', function (string $habilidad) {
    $pasajero = Pasajero::factory()->create();

    expect($pasajero->reserva->usuario->can($habilidad, $pasajero))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $pasajero))->toBeFalse();
})->with(['view', 'update']);

it('lets staff handle other passengers only with the matching permission', function (string $habilidad, string $permiso) {
    $pasajero = Pasajero::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $pasajero))->toBeTrue();
})->with([
    'view' => ['view', 'reservas.ver'],
    'update' => ['update', 'reservas.editar'],
]);
