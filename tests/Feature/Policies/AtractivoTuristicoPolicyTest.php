<?php

use App\Models\AtractivoTuristico;
use App\Models\Usuario;

it('lets any authenticated user view authorized attractions', function () {
    $usuario = Usuario::factory()->create();

    expect($usuario->can('viewAny', AtractivoTuristico::class))->toBeTrue()
        ->and($usuario->can('view', AtractivoTuristico::factory()->autorizado()->create()))->toBeTrue();
});

it('shows a pending attraction only to its owner and to those who manage the catalog', function () {
    $responsable = Usuario::factory()->create();
    $atractivo = AtractivoTuristico::factory()->create(['id_usuario' => $responsable->id_usuario]);

    expect($responsable->can('view', $atractivo))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['atractivos.editar'])->create()->can('view', $atractivo))->toBeTrue()
        ->and(Usuario::factory()->create()->can('view', $atractivo))->toBeFalse();
});

it('lets a role manage attractions only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'create' ? AtractivoTuristico::class : AtractivoTuristico::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'create' => ['create', 'atractivos.crear'],
    'update' => ['update', 'atractivos.editar'],
    'delete' => ['delete', 'atractivos.eliminar'],
]);

it('lets administrators manage attractions', function (string $habilidad) {
    $argumento = $habilidad === 'create' ? AtractivoTuristico::class : AtractivoTuristico::factory()->create();

    expect(Usuario::factory()->administrador()->create()->can($habilidad, $argumento))->toBeTrue();
})->with(['create', 'update', 'delete']);

it('lets only a role with atractivos.acreditar accredit attractions', function () {
    expect(Usuario::factory()->conPermisos(['atractivos.acreditar'])->create()->can('acreditar', AtractivoTuristico::class))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['atractivos.editar'])->create()->can('acreditar', AtractivoTuristico::class))->toBeFalse()
        ->and(Usuario::factory()->administrador()->create()->can('acreditar', AtractivoTuristico::class))->toBeTrue();
});
