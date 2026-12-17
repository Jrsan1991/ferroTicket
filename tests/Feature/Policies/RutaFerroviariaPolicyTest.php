<?php

use App\Models\RutaFerroviaria;
use App\Models\Usuario;

it('lets any authenticated user view routes', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', RutaFerroviaria::class))->toBeTrue()
        ->and($usuario->can('view', RutaFerroviaria::factory()->create()))->toBeTrue();
});

it('lets a role manage routes only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'create' ? RutaFerroviaria::class : RutaFerroviaria::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'create' => ['create', 'rutas.crear'],
    'update' => ['update', 'rutas.editar'],
    'delete' => ['delete', 'rutas.eliminar'],
]);

it('lets administrators manage routes', function (string $habilidad) {
    $argumento = $habilidad === 'create' ? RutaFerroviaria::class : RutaFerroviaria::factory()->create();

    expect(Usuario::factory()->administrador()->create()->can($habilidad, $argumento))->toBeTrue();
})->with(['create', 'update', 'delete']);
