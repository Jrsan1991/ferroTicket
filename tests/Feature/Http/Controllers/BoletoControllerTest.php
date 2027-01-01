<?php

use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the tickets', function () {
    $this->getJson(route('boletos.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists only the tickets of the user reservations without boletos.ver', function () {
        $usuario = Usuario::factory()->create();
        $propio = Boleto::factory()->for(Reserva::factory()->for($usuario, 'usuario'))->create();
        Boleto::factory()->create();

        $this->actingAs($usuario)
            ->getJson(route('boletos.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_boleto', $propio->id_boleto);
    });

    it('renders the boletos/Index Inertia page for browser requests', function () {
        $usuario = Usuario::factory()->create();
        $propio = Boleto::factory()->for(Reserva::factory()->for($usuario, 'usuario'))->create();

        $this->actingAs($usuario)
            ->get(route('boletos.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('boletos/Index')
                ->has('boletos', 1)
                ->where('boletos.0.id_boleto', $propio->id_boleto)
                ->where('puedeAnular', false)
                ->where('puedeVerTodos', false));
    });
});

describe('show', function () {
    it('returns 403 for a ticket of another user', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('boletos.show', Boleto::factory()->create()))
            ->assertForbidden();
    });

    it('renders the boletos/Show Inertia page for an authorized user', function () {
        $usuario = Usuario::factory()->conPermisos(['boletos.ver', 'boletos.anular'])->create();
        $boleto = Boleto::factory()->create();

        $this->actingAs($usuario)
            ->get(route('boletos.show', $boleto))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('boletos/Show')
                ->where('boleto.id_boleto', $boleto->id_boleto)
                ->where('puedeAnular', true));
    });
});

describe('update', function () {
    it('voids the ticket and releases its seat', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
        $boleto = Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create();

        $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
            ->patchJson(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado', 'motivo' => 'Pedido del pasajero'])
            ->assertOk()
            ->assertJsonPath('estado_boleto', 'Anulado');

        expect($viaje->fresh()->asientos_disponibles)->toBe(10);
    });

    it('requires the reason to void a ticket', function () {
        $boleto = Boleto::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
            ->patchJson(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('motivo');

        expect($boleto->fresh()->estado_boleto)->toBe('Emitido');
    });

    it('voids the ticket and redirects back on an Inertia form submission', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
        $boleto = Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create();

        $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
            ->from(route('boletos.show', $boleto))
            ->patch(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado', 'motivo' => 'Pedido del pasajero'])
            ->assertRedirect(route('boletos.show', $boleto));

        expect($boleto->fresh()->estado_boleto)->toBe('Anulado');
        expect($viaje->fresh()->asientos_disponibles)->toBe(10);
    });

    it('returns 409 when the ticket was already used', function () {
        $boleto = Boleto::factory()->usado()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
            ->patchJson(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado', 'motivo' => 'Pedido del pasajero'])
            ->assertConflict()
            ->assertJsonPath('mensaje', 'No se puede anular un boleto en estado Usado');
    });

    it('redirects back without voiding when an Inertia request tries to void a used ticket', function () {
        $boleto = Boleto::factory()->usado()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
            ->from(route('boletos.show', $boleto))
            ->patch(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado', 'motivo' => 'Pedido del pasajero'])
            ->assertRedirect(route('boletos.show', $boleto));

        expect($boleto->fresh()->estado_boleto)->toBe('Usado');
    });

    it('returns 403 without the boletos.anular permission', function () {
        $boleto = Boleto::factory()->create();

        $this->actingAs($boleto->reserva->usuario)
            ->patchJson(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado'])
            ->assertForbidden();

        expect($boleto->fresh()->estado_boleto)->toBe('Emitido');
    });
});
