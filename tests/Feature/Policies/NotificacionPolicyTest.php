<?php

use App\Models\Notificacion;
use App\Models\Usuario;

it('lets only the recipient view, read and delete a notification', function (string $habilidad) {
    $notificacion = Notificacion::factory()->create();

    expect($notificacion->usuario->can($habilidad, $notificacion))->toBeTrue()
        ->and(Usuario::factory()->administrador()->create()->can($habilidad, $notificacion))->toBeFalse();
})->with(['view', 'update', 'delete']);

it('lets only a user with notificaciones.enviar send notifications', function () {
    expect(Usuario::factory()->conPermisos(['notificaciones.enviar'])->create()->can('create', Notificacion::class))->toBeTrue()
        ->and(Usuario::factory()->create()->can('create', Notificacion::class))->toBeFalse();
});
