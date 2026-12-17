<?php

use App\Models\Reserva;
use App\Models\Usuario;

it('lets any authenticated user list and make reservations', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', Reserva::class))->toBeTrue()
        ->and($usuario->can('create', Reserva::class))->toBeTrue();
});

it('lets the owner view and cancel their reservation', function (string $habilidad) {
    $reserva = Reserva::factory()->create();

    expect($reserva->usuario->can($habilidad, $reserva))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $reserva))->toBeFalse();
})->with(['view', 'update']);

it('lets staff handle other reservations only with the matching permission', function (string $habilidad, string $permiso) {
    $reserva = Reserva::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $reserva))->toBeTrue();
})->with([
    'view' => ['view', 'reservas.ver'],
    'update' => ['update', 'reservas.editar'],
]);
