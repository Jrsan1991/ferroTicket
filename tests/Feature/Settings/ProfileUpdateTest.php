<?php

use App\Models\Usuario;

test('profile page is displayed', function () {
    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->get(route('profile.edit'));

    $response->assertOk();
});

test('profile information can be updated', function () {
    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'test@example.com',
            'username' => 'nuevo_usuario',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->nombre)->toBe('Test');
    expect($user->apellido)->toBe('User');
    expect($user->email)->toBe('test@example.com');
    expect($user->username)->toBe('nuevo_usuario');
    expect($user->email_verified_at)->toBeNull();
});

test('username must be unique', function () {
    Usuario::factory()->create(['username' => 'ocupado']);

    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => $user->email,
            'username' => 'ocupado',
        ]);

    $response
        ->assertSessionHasErrors('username')
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->username)->not->toBe('ocupado');
});

test('email is stored in lowercase so the user can still log in', function () {
    $user = Usuario::factory()->create();

    $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'Test@Example.com',
            'username' => $user->username,
        ])
        ->assertSessionHasNoErrors();

    expect($user->refresh()->email)->toBe('test@example.com');

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => 'Test@Example.com',
        'password' => 'password',
    ]);

    $this->assertAuthenticatedAs($user);
});

test('email must be unique regardless of case', function () {
    Usuario::factory()->create(['email' => 'taken@example.com']);

    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->patch(route('profile.update'), [
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => 'Taken@Example.com',
            'username' => $user->username,
        ]);

    $response
        ->assertSessionHasErrors('email')
        ->assertRedirect(route('profile.edit'));
});

test('email verification status is unchanged when the email address is unchanged', function () {
    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->patch(route('profile.update'), [
            'nombre' => 'Test',
            'apellido' => 'User',
            'email' => $user->email,
            'username' => $user->username,
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('user can delete their account', function () {
    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password' => 'password',
        ]);

    $response
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertGuest();
    expect($user->fresh())
        ->activo->toBeFalse()
        ->motivo_baja->toBe('Baja solicitada por el titular de la cuenta');
});

test('correct password must be provided to delete account', function () {
    $user = Usuario::factory()->create();

    $response = $this
        ->actingAs($user)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), [
            'password' => 'wrong-password',
        ]);

    $response
        ->assertSessionHasErrors('password')
        ->assertRedirect(route('profile.edit'));

    expect($user->fresh())->not->toBeNull();
});
