<?php

use App\Models\Rol;
use App\Models\Usuario;

it('lets roles with roles.ver view roles', function () {
    $usuario = Usuario::factory()->conPermisos(['roles.ver'])->create();

    expect($usuario->can('viewAny', Rol::class))->toBeTrue()
        ->and($usuario->can('view', Rol::factory()->create()))->toBeTrue();
});

it('forbids viewing roles without roles.ver', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', Rol::class))->toBeFalse()
        ->and($usuario->can('view', Rol::factory()->create()))->toBeFalse();
});

it('lets only administrators manage roles', function (string $habilidad) {
    $argumento = $habilidad === 'create' ? Rol::class : Rol::factory()->create();
    $conTodosLosPermisos = Usuario::factory()
        ->conPermisos(['roles.ver', 'roles.crear', 'roles.editar', 'roles.eliminar'])
        ->create();

    expect(Usuario::factory()->administrador()->create()->can($habilidad, $argumento))->toBeTrue()
        ->and($conTodosLosPermisos->can($habilidad, $argumento))->toBeFalse();
})->with(['create', 'update', 'delete']);
