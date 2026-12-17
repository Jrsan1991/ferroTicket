<?php

use App\Models\Usuario;
use App\Models\Viaje;

it('lets any authenticated user view trips', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', Viaje::class))->toBeTrue()
        ->and($usuario->can('view', Viaje::factory()->create()))->toBeTrue();
});

it('lets a role manage trips only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'create' ? Viaje::class : Viaje::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'create' => ['create', 'viajes.crear'],
    'update' => ['update', 'viajes.editar'],
    'delete' => ['delete', 'viajes.eliminar'],
]);

it('lets administrators manage trips', function (string $habilidad) {
    $argumento = $habilidad === 'create' ? Viaje::class : Viaje::factory()->create();

    expect(Usuario::factory()->administrador()->create()->can($habilidad, $argumento))->toBeTrue();
})->with(['create', 'update', 'delete']);
