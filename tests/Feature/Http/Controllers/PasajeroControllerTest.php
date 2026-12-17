<?php

use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Usuario;

it('returns 401 when a guest requests the passengers', function () {
    $this->getJson(route('pasajeros.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists only the passengers of the user reservations without reservas.ver', function () {
        $usuario = Usuario::factory()->create();
        $propio = Pasajero::factory()->for(Reserva::factory()->for($usuario, 'usuario'))->create();
        Pasajero::factory()->create();

        $this->actingAs($usuario)
            ->getJson(route('pasajeros.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_pasajero', $propio->id_pasajero);
    });
});

describe('update', function () {
    it('corrects the passenger data', function () {
        $pasajero = Pasajero::factory()->create();

        $this->actingAs($pasajero->reserva->usuario)
            ->patchJson(route('pasajeros.update', $pasajero), ['nombre' => 'Corregido'])
            ->assertOk()
            ->assertJsonPath('nombre', 'Corregido');

        expect($pasajero->fresh()->nombre)->toBe('Corregido');
    });

    it('returns 422 when the identification is repeated in the same reservation', function () {
        $pasajero = Pasajero::factory()->create();
        Pasajero::factory()->for($pasajero->reserva)->create(['identificacion' => '1100000009']);

        $this->actingAs($pasajero->reserva->usuario)
            ->patchJson(route('pasajeros.update', $pasajero), ['identificacion' => '1100000009'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identificacion' => 'The identificacion has already been taken.']);
    });

    it('returns 409 when the reservation is cancelled', function () {
        $pasajero = Pasajero::factory()->for(Reserva::factory()->cancelada())->create();

        $this->actingAs($pasajero->reserva->usuario)
            ->patchJson(route('pasajeros.update', $pasajero), ['nombre' => 'Corregido'])
            ->assertConflict()
            ->assertJsonPath('mensaje', 'No se puede modificar un pasajero de una reserva cancelada');
    });

    it('returns 403 for a passenger of another user', function () {
        $pasajero = Pasajero::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('pasajeros.update', $pasajero), ['nombre' => 'Corregido'])
            ->assertForbidden();
    });
});
