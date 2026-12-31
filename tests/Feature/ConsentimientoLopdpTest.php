<?php

use App\Models\ConsentimientoLopdp;
use App\Models\Reserva;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

test('a purchase is rejected until the data protection policy is accepted', function () {
    $usuario = Usuario::factory()->sinConsentimiento()->create();

    $this->actingAs($usuario)->postJson(route('reservas.store'), [])->assertForbidden();
    $this->actingAs($usuario)->postJson(route('pagos.store'), [])->assertForbidden();
    $this->actingAs($usuario)->get(route('reservas.create'))->assertRedirect(route('dashboard'));

    expect(Reserva::exists())->toBeFalse();
});

test('after accepting the policy the purchase screens are available', function () {
    $usuario = Usuario::factory()->sinConsentimiento()->create();

    $this->actingAs($usuario)
        ->from(route('dashboard'))
        ->post(route('consentimiento.store'), ['consentimiento' => true])
        ->assertRedirect(route('dashboard'));

    $this->actingAs($usuario)->get(route('reservas.create'))->assertOk();
});

test('accepting keeps one record with the version, the origin and the moment', function () {
    $usuario = Usuario::factory()->sinConsentimiento()->create();
    $this->freezeSecond();

    foreach (range(1, 2) as $vez) {
        $this->actingAs($usuario)
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->withHeader('User-Agent', 'Navegador de prueba')
            ->post(route('consentimiento.store'), ['consentimiento' => true]);
    }

    expect(ConsentimientoLopdp::sole())
        ->id_usuario->toBe($usuario->id_usuario)
        ->version->toBe('1.0')
        ->direccion_ip->toBe('203.0.113.7')
        ->user_agent->toBe('Navegador de prueba')
        ->aceptado_en->equalTo(now())->toBeTrue();
});

test('the acceptance must be explicit', function () {
    $usuario = Usuario::factory()->sinConsentimiento()->create();

    $this->actingAs($usuario)
        ->post(route('consentimiento.store'), [])
        ->assertSessionHasErrors([
            'consentimiento' => 'Debes aceptar el tratamiento de tus datos personales para continuar.',
        ]);

    expect(ConsentimientoLopdp::exists())->toBeFalse();
});

test('a new version of the policy must be accepted again', function () {
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('privacidad.consentimientoPendiente', false));

    config()->set('lopdp.version', '2.0');

    $this->actingAs($usuario)->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('privacidad.consentimientoPendiente', true)
            ->where('privacidad.version', '2.0'));
});
