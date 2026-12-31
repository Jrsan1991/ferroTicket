<?php

use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

// Se usan sesiones en base de datos, como en la aplicación real.
beforeEach(function () {
    config()->set('session.driver', 'database');
});

/**
 * Olvida el usuario y la sesión que quedan en memoria, como ocurre entre dos peticiones reales.
 */
function olvidarEstadoDeLaPeticion(): void
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

/**
 * Inicia sesión y devuelve el identificador de sesión que recibiría el navegador.
 */
function iniciarSesionComo(Usuario $usuario): string
{
    olvidarEstadoDeLaPeticion();

    /** @var TestResponse $response */
    $response = test()->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);

    return $response->getCookie(config('session.cookie'))->getValue();
}

function abrirPanelConSesion(string $sesion): TestResponse
{
    olvidarEstadoDeLaPeticion();

    return test()->withCookie(config('session.cookie'), $sesion)->get(route('dashboard'));
}

test('the session is stored encrypted', function () {
    $usuario = Usuario::factory()->create();

    $sesion = iniciarSesionComo($usuario);

    $registro = DB::table('sessions')->where('id', $sesion)->first();

    expect($registro->user_id)->toBe($usuario->getKey())
        ->and(base64_decode($registro->payload))->not->toContain('_token');
});

test('an idle session expires and the user has to sign in again', function () {
    $sesion = iniciarSesionComo(Usuario::factory()->create());

    abrirPanelConSesion($sesion)->assertOk();

    $this->travel(config('session.lifetime') + 1)->minutes();

    abrirPanelConSesion($sesion)->assertRedirect(route('login'));
});

test('signing out invalidates the session immediately', function () {
    $sesion = iniciarSesionComo(Usuario::factory()->create());

    olvidarEstadoDeLaPeticion();
    $this->withCookie(config('session.cookie'), $sesion)->post(route('logout'))->assertRedirect(route('home'));

    expect(DB::table('sessions')->where('id', $sesion)->exists())->toBeFalse();

    abrirPanelConSesion($sesion)->assertRedirect(route('login'));
});

test('changing the password signs out the other sessions of the account', function () {
    $usuario = Usuario::factory()->create();
    $sesion = iniciarSesionComo($usuario);
    abrirPanelConSesion($sesion)->assertOk();

    $usuario->update(['password' => 'Otra-clave-segura-1']);

    abrirPanelConSesion($sesion)->assertRedirect(route('login'));
});

test('the remember me cookie expires after the configured time', function () {
    $this->freezeSecond();
    $usuario = Usuario::factory()->create();

    $response = $this->post(route('login.store'), [
        'email' => $usuario->email,
        'password' => 'password',
        'remember' => 'on',
    ]);

    expect($response->getCookie(Auth::guard()->getRecallerName())->getExpiresTime())
        ->toBe(now()->addDays(14)->getTimestamp());
});

test('validation messages are shown in Spanish', function () {
    $this->post(route('login.store'), [])->assertSessionHasErrors([
        'email' => 'El campo correo electrónico es obligatorio.',
        'password' => 'El campo contraseña es obligatorio.',
    ]);
});
