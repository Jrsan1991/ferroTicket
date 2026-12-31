<?php

use App\Http\Middleware\RequiereSegundoFactor;
use App\Models\IntentoAcceso;
use App\Models\Rol;
use App\Models\TokenMfa;
use App\Models\Usuario;
use App\Notifications\CodigoVerificacion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Laravel\Passkeys\Events\PasskeyVerified;
use Laravel\Passkeys\Passkey;

beforeEach(function () {
    config()->set('auth.mfa.activo', true);
    Notification::fake();
});

/**
 * Abre la pantalla del segundo factor y devuelve el código que llegó por correo.
 */
function pedirCodigo(Usuario $usuario): string
{
    test()->actingAs($usuario)->get(route('segundo-factor.show'))->assertOk();

    return Notification::sent($usuario, CodigoVerificacion::class)->last()->codigo;
}

function codigoIncorrecto(string $codigo): string
{
    return $codigo === '000000' ? '111111' : '000000';
}

test('an administrator must confirm a second factor before using the panel', function () {
    $admin = Usuario::factory()->administrador()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

    $this->get(route('usuarios.index'))->assertRedirect(route('segundo-factor.show'));

    $this->get(route('segundo-factor.show'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/SegundoFactor')
            ->has('expiraEn')
            ->has('reenvioEn'));

    $codigo = Notification::sent($admin, CodigoVerificacion::class)->sole()->codigo;

    expect(TokenMfa::sole()->codigo)->not->toBe($codigo);

    $this->post(route('segundo-factor.store'), ['codigo' => $codigo])
        ->assertRedirect(route('usuarios.index'));

    $this->get(route('usuarios.index'))->assertOk();
});

test('the security role also requires a second factor', function () {
    $seguridad = Usuario::factory()->for(Rol::factory()->state(['tipo_rol' => 'Seguridad']), 'rol')->create();

    $this->actingAs($seguridad)->get(route('dashboard'))->assertRedirect(route('segundo-factor.show'));
});

test('other roles are not asked for a second factor', function () {
    $this->actingAs(Usuario::factory()->create())->get(route('dashboard'))->assertOk();

    Notification::assertNothingSent();
});

test('nothing else is reachable while the second factor is pending', function () {
    $this->actingAs(Usuario::factory()->administrador()->create());

    $this->getJson(route('usuarios.index'))->assertForbidden();
    // Sin esto, quien solo conoce la contraseña podría registrar su propia app autenticadora.
    $this->post(route('two-factor.enable'))->assertRedirect(route('segundo-factor.show'));
    $this->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});

test('reloading the screen does not send another code while one is valid', function () {
    $admin = Usuario::factory()->administrador()->create();

    pedirCodigo($admin);
    pedirCodigo($admin);

    Notification::assertSentToTimes($admin, CodigoVerificacion::class, 1);
});

test('a wrong code is rejected', function () {
    $admin = Usuario::factory()->administrador()->create();
    $codigo = pedirCodigo($admin);

    $this->post(route('segundo-factor.store'), ['codigo' => codigoIncorrecto($codigo)])
        ->assertSessionHasErrors(['codigo' => 'El código no es correcto.']);

    $this->get(route('dashboard'))->assertRedirect(route('segundo-factor.show'));
});

test('an expired code is rejected', function () {
    $codigo = pedirCodigo(Usuario::factory()->administrador()->create());

    $this->travel(11)->minutes();

    $this->post(route('segundo-factor.store'), ['codigo' => $codigo])
        ->assertSessionHasErrors(['codigo' => 'El código venció. Solicita uno nuevo.']);
});

test('a used code cannot be used again', function () {
    $codigo = pedirCodigo(Usuario::factory()->administrador()->create());

    $this->post(route('segundo-factor.store'), ['codigo' => $codigo])->assertRedirect(route('dashboard'));
    session()->forget(RequiereSegundoFactor::CLAVE_SESION);

    $this->post(route('segundo-factor.store'), ['codigo' => $codigo])
        ->assertSessionHasErrors(['codigo' => 'Ese código ya fue utilizado. Solicita uno nuevo.']);
});

test('a code is voided after too many wrong attempts', function () {
    // Aquí se prueba el límite del propio código; el bloqueo de la cuenta se prueba aparte.
    config()->set('auth.bloqueo.intentos', 100);

    $codigo = pedirCodigo(Usuario::factory()->administrador()->create());

    foreach (range(1, TokenMfa::MAX_INTENTOS) as $intento) {
        $this->post(route('segundo-factor.store'), ['codigo' => codigoIncorrecto($codigo)]);
    }

    $this->post(route('segundo-factor.store'), ['codigo' => $codigo])
        ->assertSessionHasErrors(['codigo' => 'Demasiados intentos con este código. Solicita uno nuevo.']);
});

test('wrong second factor codes lock the account and end the session', function () {
    $admin = Usuario::factory()->administrador()->create();
    $codigo = pedirCodigo($admin);

    foreach (range(1, 4) as $intento) {
        $this->post(route('segundo-factor.store'), ['codigo' => codigoIncorrecto($codigo)])
            ->assertSessionHasErrors('codigo');
    }

    $this->post(route('segundo-factor.store'), ['codigo' => codigoIncorrecto($codigo)])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(IntentoAcceso::bloqueadoHasta($admin->email))->not->toBeNull();
});

test('the password alone does not count as a successful sign in for an administrator', function () {
    $admin = Usuario::factory()->administrador()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);

    expect(IntentoAcceso::where('exitoso', true)->exists())->toBeFalse();

    $this->get(route('segundo-factor.show'));
    $codigo = Notification::sent($admin, CodigoVerificacion::class)->sole()->codigo;
    $this->post(route('segundo-factor.store'), ['codigo' => $codigo]);

    expect(IntentoAcceso::where('exitoso', true)->sole()->id_usuario)->toBe($admin->id_usuario);
});

test('a new code can be requested after a short wait and voids the previous one', function () {
    $admin = Usuario::factory()->administrador()->create();
    pedirCodigo($admin);

    $this->post(route('segundo-factor.reenviar'))->assertSessionHasErrors('codigo');
    Notification::assertSentToTimes($admin, CodigoVerificacion::class, 1);

    $this->travel(61)->seconds();

    $this->post(route('segundo-factor.reenviar'))->assertSessionHasNoErrors();
    Notification::assertSentToTimes($admin, CodigoVerificacion::class, 2);

    expect(TokenMfa::oldest('id_token')->first()->motivoRechazo())->toBe('El código venció. Solicita uno nuevo.');
});

test('signing in with the authenticator app already satisfies the second factor', function () {
    $admin = Usuario::factory()->administrador()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1']);

    $this->get(route('dashboard'))->assertOk();
    Notification::assertNothingSent();
});

test('signing in with a passkey already satisfies the second factor', function () {
    $admin = Usuario::factory()->administrador()->create();
    request()->setLaravelSession(session()->driver());

    // Verificar la passkey no basta: el acceso todavía puede rechazarse.
    event(new PasskeyVerified($admin, new Passkey));
    expect(session(RequiereSegundoFactor::CLAVE_SESION))->toBeNull();

    Auth::login($admin);
    expect(session(RequiereSegundoFactor::CLAVE_SESION))->toBe($admin->id_usuario);
});
