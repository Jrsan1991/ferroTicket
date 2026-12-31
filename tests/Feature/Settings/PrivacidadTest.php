<?php

use App\Models\Reserva;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

test('the privacy screen lists the acceptances of the signed in user', function () {
    Usuario::factory()->create();

    $this->actingAs(Usuario::factory()->create())
        ->get(route('privacidad.edit'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('settings/Privacidad')
            ->has('consentimientos', 1)
            ->where('consentimientos.0.version', '1.0'));
});

test('a user downloads a copy of their own data without secrets', function () {
    $usuario = Usuario::factory()->withTwoFactor()->create();
    $propia = Reserva::factory()->for($usuario, 'usuario')->create();
    Reserva::factory()->create();

    $this->actingAs($usuario)
        ->get(route('privacidad.exportar'))
        ->assertOk()
        ->assertDownload('mis-datos.json')
        ->assertJsonPath('cuenta.email', $usuario->email)
        ->assertJsonCount(1, 'reservas')
        ->assertJsonPath('reservas.0.id_reserva', $propia->id_reserva)
        ->assertJsonCount(1, 'consentimientos')
        ->assertJsonMissingPath('cuenta.password')
        ->assertJsonMissingPath('cuenta.two_factor_secret')
        ->assertJsonMissingPath('cuenta.remember_token');
});

test('guests cannot reach the privacy data', function () {
    $this->get(route('privacidad.exportar'))->assertRedirect(route('login'));
});
