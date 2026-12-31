<?php

use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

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
        Pasajero::factory()->for($pasajero->reserva)->create(['identificacion' => '1100000007']);

        $this->actingAs($pasajero->reserva->usuario)
            ->patchJson(route('pasajeros.update', $pasajero), ['identificacion' => '1100000007'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['identificacion' => 'El valor de identificación ya está registrado.']);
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

describe('inertia views', function () {
    it('renders pasajeros/Index with only the passengers of own reservations', function () {
        $usuario = Usuario::factory()->create();
        $propio = Pasajero::factory()->for(Reserva::factory()->for($usuario, 'usuario'), 'reserva')->create();
        Pasajero::factory()->create();

        $this->actingAs($usuario)
            ->get(route('pasajeros.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('pasajeros/Index')
                ->has('pasajeros', 1)
                ->where('pasajeros.0.id_pasajero', $propio->id_pasajero)
                ->where('puedeVerTodos', false));
    });

    it('renders pasajeros/Show and allows editing for the owner', function () {
        $pasajero = Pasajero::factory()->create();

        $this->actingAs($pasajero->reserva->usuario)
            ->get(route('pasajeros.show', $pasajero))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('pasajeros/Show')
                ->where('pasajero.id_pasajero', $pasajero->id_pasajero)
                ->where('puedeEditar', true));
    });

    it('does not allow editing passengers of a cancelled reservation', function () {
        $pasajero = Pasajero::factory()->for(Reserva::factory()->cancelada(), 'reserva')->create();

        $this->actingAs($pasajero->reserva->usuario)
            ->get(route('pasajeros.show', $pasajero))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('puedeEditar', false));
    });

    it('redirects back after updating via browser form and keeps cancelled ones unchanged', function () {
        $pasajero = Pasajero::factory()->create(['nombre' => 'Ana']);

        $this->actingAs($pasajero->reserva->usuario)->from(route('pasajeros.show', $pasajero))
            ->put(route('pasajeros.update', $pasajero), ['nombre' => 'Mariana'])
            ->assertRedirect(route('pasajeros.show', $pasajero));

        expect($pasajero->fresh()->nombre)->toBe('Mariana');

        $cancelado = Pasajero::factory()->for(Reserva::factory()->cancelada(), 'reserva')->create(['nombre' => 'Luis']);

        $this->actingAs($cancelado->reserva->usuario)->from(route('pasajeros.show', $cancelado))
            ->put(route('pasajeros.update', $cancelado), ['nombre' => 'Carlos'])
            ->assertRedirect(route('pasajeros.show', $cancelado));

        expect($cancelado->fresh()->nombre)->toBe('Luis');
    });
});
