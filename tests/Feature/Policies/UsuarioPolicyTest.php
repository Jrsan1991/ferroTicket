<?php

use App\Models\Rol;
use App\Models\Usuario;

it('grants a class ability only to roles with its permission', function (string $habilidad, string $permiso) {
    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, Usuario::class))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['otro.permiso'])->create()->can($habilidad, Usuario::class))->toBeFalse()
        ->and(Usuario::factory()->administrador()->create()->can($habilidad, Usuario::class))->toBeTrue();
})->with([
    'viewAny' => ['viewAny', 'usuarios.ver'],
    'create' => ['create', 'usuarios.crear'],
]);

it('lets a user view their own profile without the permission', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('view', $usuario))->toBeTrue();
});

it('decides whether a user can view another user', function (array $permisos, bool $esperado) {
    $usuario = Usuario::factory()->conPermisos($permisos)->create();

    expect($usuario->can('view', Usuario::factory()->create()))->toBe($esperado);
})->with([
    'with usuarios.ver' => [['usuarios.ver'], true],
    'without usuarios.ver' => [[], false],
]);

it('decides whether a user can manage another user', function (string $habilidad, string $actor, string $objetivo, bool $esperado) {
    $estados = [
        'administrador' => fn () => Usuario::factory()->administrador()->create(),
        'con permiso' => fn () => Usuario::factory()->conPermisos(['usuarios.editar', 'usuarios.eliminar'])->create(),
        'sin permiso' => fn () => Usuario::factory()->create(),
    ];

    expect($estados[$actor]()->can($habilidad, $estados[$objetivo]()))->toBe($esperado);
})->with(['update', 'delete'])->with([
    'administrator on administrator' => ['administrador', 'administrador', true],
    'administrator on regular user' => ['administrador', 'sin permiso', true],
    'permitted user on regular user' => ['con permiso', 'sin permiso', true],
    'permitted user on administrator' => ['con permiso', 'administrador', false],
    'unpermitted user on regular user' => ['sin permiso', 'sin permiso', false],
]);

it('does not let a user manage an account with privileges they lack', function (string $habilidad, array $permisosObjetivo, bool $esperado) {
    $actor = Usuario::factory()->conPermisos(['usuarios.editar', 'usuarios.eliminar', 'pagos.ver'])->create();
    $objetivo = Usuario::factory()->conPermisos($permisosObjetivo)->create();

    expect($actor->can($habilidad, $objetivo))->toBe($esperado);
})->with(['update', 'delete'])->with([
    'a subset of the own permissions' => [['pagos.ver'], true],
    'a permission the actor lacks' => [['pagos.ver', 'pagos.editar'], false],
]);

it('forbids deactivating the own account or one that is already inactive', function () {
    $administrador = Usuario::factory()->administrador()->create();

    expect($administrador->can('delete', $administrador))->toBeFalse()
        ->and($administrador->can('delete', Usuario::factory()->inactivo()->create()))->toBeFalse();
});

it('allows only administrators to change the role of an account', function () {
    $objetivo = Usuario::factory()->create();

    expect(Usuario::factory()->administrador()->create()->can('cambiarRol', $objetivo))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['usuarios.editar'])->create()->can('cambiarRol', $objetivo))->toBeFalse();
});

it('lets only administrators assign a role that grants permissions', function () {
    $rol = Rol::factory()->conPermisos(['pagos.ver'])->create();

    expect(Usuario::factory()->administrador()->create()->can('asignarRol', [Usuario::class, $rol]))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['usuarios.crear'])->create()->can('asignarRol', [Usuario::class, $rol]))->toBeFalse();
});

it('decides who can assign a role', function (bool $actorEsAdministrador, bool $rolEsAdministrador, bool $esperado) {
    $actor = $actorEsAdministrador
        ? Usuario::factory()->administrador()->create()
        : Usuario::factory()->conPermisos(['usuarios.crear', 'usuarios.editar'])->create();
    $rol = $rolEsAdministrador ? Rol::factory()->administrador()->create() : Rol::factory()->create();

    expect($actor->can('asignarRol', [Usuario::class, $rol]))->toBe($esperado);
})->with([
    'administrator assigns administrator role' => [true, true, true],
    'administrator assigns regular role' => [true, false, true],
    'non-administrator assigns regular role' => [false, false, true],
    'non-administrator assigns administrator role' => [false, true, false],
]);
