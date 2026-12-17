<?php

use App\Models\Pago;
use App\Models\Usuario;

it('lets the reservation owner or a user with pagos.ver view the payment', function () {
    $pago = Pago::factory()->create();

    expect($pago->reserva->usuario->can('view', $pago))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['pagos.ver'])->create()->can('view', $pago))->toBeTrue()
        ->and(Usuario::factory()->create()->can('view', $pago))->toBeFalse();
});

it('lets a role register and decide payments only with the matching permission', function (string $habilidad, string $permiso) {
    $argumento = $habilidad === 'create' ? Pago::class : Pago::factory()->create();

    expect(Usuario::factory()->conPermisos([$permiso])->create()->can($habilidad, $argumento))->toBeTrue()
        ->and(Usuario::factory()->create()->can($habilidad, $argumento))->toBeFalse();
})->with([
    'create' => ['create', 'pagos.registrar'],
    'update' => ['update', 'pagos.editar'],
]);
