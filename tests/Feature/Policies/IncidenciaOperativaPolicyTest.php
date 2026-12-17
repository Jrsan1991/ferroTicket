<?php

use App\Models\IncidenciaOperativa;
use App\Models\Usuario;

it('lets a role handle operational incidents only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = in_array($habilidad, ['viewAny', 'create'], true) ? IncidenciaOperativa::class : IncidenciaOperativa::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'viewAny' => ['viewAny', 'incidencias.ver'],
    'view' => ['view', 'incidencias.ver'],
    'create' => ['create', 'incidencias.crear'],
    'update' => ['update', 'incidencias.editar'],
    'delete' => ['delete', 'incidencias.eliminar'],
]);
