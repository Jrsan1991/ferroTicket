<?php

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;

it('lets only a user with bitacora.ver read the audit log', function (string $habilidad) {
    $argumento = $habilidad === 'viewAny' ? BitacoraAuditoria::class : BitacoraAuditoria::factory()->create();

    expect(Usuario::factory()->conPermisos(['bitacora.ver'])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with(['viewAny', 'view']);
