<?php

use App\Models\Usuario;
use App\Models\ValidacionAbordaje;

it('lets a role use boarding validations only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'view' ? ValidacionAbordaje::factory()->create() : ValidacionAbordaje::class;

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'viewAny' => ['viewAny', 'validaciones.ver'],
    'view' => ['view', 'validaciones.ver'],
    'create' => ['create', 'validaciones.registrar'],
]);
