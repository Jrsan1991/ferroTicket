<?php

use App\Models\ConsentimientoLopdp;
use App\Models\Usuario;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'nombre' => 'Test',
        'apellido' => 'User',
        'identificacion' => '1234567890',
        'email' => 'test@example.com',
        'username' => 'testuser',
        'password' => 'password',
        'password_confirmation' => 'password',
        'consentimiento' => true,
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseHas('usuarios', ['email' => 'test@example.com', 'username' => 'testuser']);
    expect(Usuario::where('email', 'test@example.com')->sole()->rol->nombre)->toBe('Turista');
});

test('registration records which version of the data protection policy was accepted', function () {
    $this->post(route('register.store'), [
        'nombre' => 'Test',
        'apellido' => 'User',
        'identificacion' => '1234567890',
        'email' => 'test@example.com',
        'username' => 'testuser',
        'password' => 'password',
        'password_confirmation' => 'password',
        'consentimiento' => true,
    ]);

    expect(ConsentimientoLopdp::sole())
        ->id_usuario->toBe(Usuario::sole()->id_usuario)
        ->version->toBe('1.0')
        ->direccion_ip->toBe('127.0.0.1')
        ->aceptado_en->not->toBeNull();
});

test('registration is rejected without accepting the data protection policy', function () {
    $this->post(route('register.store'), [
        'nombre' => 'Test',
        'apellido' => 'User',
        'identificacion' => '1234567890',
        'email' => 'test@example.com',
        'username' => 'testuser',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors([
        'consentimiento' => 'Debes aceptar el tratamiento de tus datos personales para continuar.',
    ]);

    $this->assertGuest();
    expect(Usuario::exists())->toBeFalse();
});

test('registration requires a unique username', function () {
    Usuario::factory()->create(['username' => 'testuser']);

    $response = $this->post(route('register.store'), [
        'nombre' => 'Test',
        'apellido' => 'User',
        'identificacion' => '1234567890',
        'email' => 'test@example.com',
        'username' => 'testuser',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('username');
    $this->assertGuest();
});
