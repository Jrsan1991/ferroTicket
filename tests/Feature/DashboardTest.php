<?php

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = Usuario::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('dashboard shows only the own reservations to users without reservas.ver', function () {
    $usuario = Usuario::factory()->create();
    Reserva::factory()->for($usuario, 'usuario')->create();
    Reserva::factory()->create();

    $this->actingAs($usuario)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard')
            ->where('alcanceGlobal', false)
            ->where('indicadores.reservasPendientes', 1)
            ->where('indicadores.ingresos', null)
            ->has('reservasRecientes', 1));
});

test('dashboard shows global figures and income to users with the permissions', function () {
    Reserva::factory()->count(2)->create();
    Pago::factory()->create(['estado_pago' => 'Aprobado', 'monto' => 25]);
    Pago::factory()->create(['estado_pago' => 'Rechazado', 'monto' => 99]);
    $viaje = Viaje::factory()->create(['asientos_disponibles' => 5]);

    $this->actingAs(Usuario::factory()->conPermisos(['reservas.ver', 'pagos.ver'])->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('alcanceGlobal', true)
            ->where('indicadores.ingresos', 25)
            ->where('proximosViajes', fn ($viajes) => collect($viajes)->contains('id_viaje', $viaje->id_viaje)));
});
