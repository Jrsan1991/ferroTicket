<?php

use App\Models\IntentoAcceso;
use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

/**
 * Intenta iniciar sesión, por defecto con una contraseña equivocada.
 */
function intentarAcceder(string $email, string $password = 'incorrecta'): TestResponse
{
    // Pasado un minuto, el límite de peticiones no interfiere con el bloqueo que se prueba aquí.
    test()->travel(61)->seconds();

    return test()->post(route('login.store'), ['email' => $email, 'password' => $password]);
}

function fallarAccesos(string $email, int $veces): void
{
    foreach (range(1, $veces) as $intento) {
        intentarAcceder($email);
    }
}

test('the account is locked at the fifth consecutive failed attempt', function () {
    $usuario = Usuario::factory()->create();

    fallarAccesos($usuario->email, 4);
    expect(IntentoAcceso::bloqueadoHasta($usuario->email))->toBeNull();

    intentarAcceder($usuario->email)->assertSessionHasErrors([
        'email' => 'Cuenta bloqueada por demasiados intentos fallidos. Inténtalo de nuevo en 15 minutos.',
    ]);

    intentarAcceder($usuario->email, 'password')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('the lock is lifted after 15 minutes and the count starts over', function () {
    $usuario = Usuario::factory()->create();
    fallarAccesos($usuario->email, 5);

    $this->travel(15)->minutes();
    fallarAccesos($usuario->email, 4);

    expect(IntentoAcceso::bloqueadoHasta($usuario->email))->toBeNull();

    intentarAcceder($usuario->email, 'password')->assertSessionHasNoErrors();
    $this->assertAuthenticatedAs($usuario);
});

test('a successful sign in starts the count over', function () {
    $usuario = Usuario::factory()->create();

    fallarAccesos($usuario->email, 4);
    intentarAcceder($usuario->email, 'password');
    $this->assertAuthenticated();
    $this->post(route('logout'));
    fallarAccesos($usuario->email, 4);

    expect(IntentoAcceso::bloqueadoHasta($usuario->email))->toBeNull();
});

test('attempts made while locked are recorded but do not extend the lock', function () {
    $usuario = Usuario::factory()->create();
    fallarAccesos($usuario->email, 5);
    $hasta = IntentoAcceso::bloqueadoHasta($usuario->email);

    fallarAccesos($usuario->email, 3);

    expect(IntentoAcceso::bloqueadoHasta($usuario->email)->equalTo($hasta))->toBeTrue()
        ->and(IntentoAcceso::where('motivo', IntentoAcceso::MOTIVO_BLOQUEADA)->count())->toBe(3);
});

test('an email without an account is locked the same way, so nothing is revealed', function () {
    fallarAccesos('nadie@example.com', 5);

    expect(IntentoAcceso::bloqueadoHasta('nadie@example.com'))->not->toBeNull()
        ->and(IntentoAcceso::whereNotNull('id_usuario')->exists())->toBeFalse();
});

test('every attempt leaves evidence of who, from where and why', function () {
    $usuario = Usuario::factory()->create();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->withHeader('User-Agent', 'Navegador de prueba')
        ->post(route('login.store'), ['email' => $usuario->email, 'password' => 'incorrecta']);

    expect(IntentoAcceso::sole())
        ->id_usuario->toBe($usuario->id_usuario)
        ->email->toBe($usuario->email)
        ->direccion_ip->toBe('203.0.113.7')
        ->user_agent->toBe('Navegador de prueba')
        ->exitoso->toBeFalse()
        ->motivo->toBe('Credenciales incorrectas')
        ->created_at->not->toBeNull();
});

test('the login screen says until when the account is locked', function () {
    $usuario = Usuario::factory()->create();
    fallarAccesos($usuario->email, 4);

    $this->followingRedirects()
        ->from(route('login'))
        ->post(route('login.store'), ['email' => $usuario->email, 'password' => 'incorrecta'])
        ->assertInertia(fn (AssertableInertia $page) => $page->component('auth/Login')->has('bloqueadoHasta'));
});

test('resetting the password by email lifts the lock', function () {
    Notification::fake();
    $usuario = Usuario::factory()->create();
    fallarAccesos($usuario->email, 5);

    $this->post(route('password.email'), ['email' => $usuario->email]);
    $this->post(route('password.update'), [
        'token' => Notification::sent($usuario, ResetPassword::class)->sole()->token,
        'email' => $usuario->email,
        'password' => 'clave-nueva-123',
        'password_confirmation' => 'clave-nueva-123',
    ])->assertSessionHasNoErrors();

    intentarAcceder($usuario->email, 'clave-nueva-123');
    $this->assertAuthenticated();
});

test('wrong authenticator codes also lock the account and discard the pending sign in', function () {
    $usuario = Usuario::factory()->withTwoFactor()->create();
    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);

    foreach (range(1, 5) as $intento) {
        $this->travel(61)->seconds();
        $respuesta = $this->post(route('two-factor.login.store'), ['recovery_code' => 'codigo-falso']);
    }

    $respuesta->assertRedirect(route('login'))->assertSessionHasErrors('email');
    expect(session('login.id'))->toBeNull();
    $this->assertGuest();
});

test('a locked account cannot sign in with a passkey either', function () {
    $usuario = Usuario::factory()->create();
    fallarAccesos($usuario->email, 5);
    request()->setLaravelSession(session()->driver());

    Passkeys::allowsLogin(request(), (new Passkey)->setRelation('user', $usuario));
})->throws(ValidationException::class, 'Cuenta bloqueada');

test('too many requests from the website show a form error instead of a bare 429', function () {
    $usuario = Usuario::factory()->create();
    RateLimiter::increment(md5('login'.implode('|', [$usuario->email, '127.0.0.1'])), amount: 5);

    $this->withHeader('X-Inertia', 'true')
        ->from(route('login'))
        ->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});
