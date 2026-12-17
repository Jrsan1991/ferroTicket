<?php

use App\Models\Boleto;
use App\Models\Usuario;

it('lets the reservation owner or a user with boletos.ver view the ticket', function () {
    $boleto = Boleto::factory()->create();

    expect($boleto->reserva->usuario->can('view', $boleto))->toBeTrue()
        ->and(Usuario::factory()->conPermisos(['boletos.ver'])->create()->can('view', $boleto))->toBeTrue()
        ->and(Usuario::factory()->create()->can('view', $boleto))->toBeFalse();
});

it('lets only a user with boletos.anular void tickets, not even the owner', function () {
    $boleto = Boleto::factory()->create();

    expect(Usuario::factory()->conPermisos(['boletos.anular'])->create()->can('anular', $boleto))->toBeTrue()
        ->and($boleto->reserva->usuario->can('anular', $boleto))->toBeFalse();
});
