<?php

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
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
    $this->assertDatabaseHas('usuarios', ['email' => 'test@example.com', 'username' => 'testuser']);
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
