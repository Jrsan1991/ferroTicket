<?php

use App\Models\Tarifa;
use App\Models\Usuario;

it('lets any authenticated user view fares', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', Tarifa::class))->toBeTrue()
        ->and($usuario->can('view', Tarifa::factory()->create()))->toBeTrue();
});

it('lets a role manage fares only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'create' ? Tarifa::class : Tarifa::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'create' => ['create', 'tarifas.crear'],
    'update' => ['update', 'tarifas.editar'],
    'delete' => ['delete', 'tarifas.eliminar'],
]);

it('lets administrators manage fares', function (string $habilidad) {
    $argumento = $habilidad === 'create' ? Tarifa::class : Tarifa::factory()->create();

    expect(Usuario::factory()->administrador()->create()->can($habilidad, $argumento))->toBeTrue();
})->with(['create', 'update', 'delete']);
