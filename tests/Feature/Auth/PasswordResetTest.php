<?php

use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::resetPasswords());
});

test('reset password link screen can be rendered', function () {
    $response = $this->get(route('password.request'));

    $response->assertOk();
});

test('reset password link can be requested', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class);
});

test('reset password screen can be rendered', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
        $response = $this->get(route('password.reset', $notification->token));

        $response->assertOk();

        return true;
    });
});

test('password can be reset with valid token', function () {
    Notification::fake();

    $user = Usuario::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $response = $this->post(route('password.update'), [
            'token' => $notification->token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        return true;
    });
});

test('password cannot be reset with invalid token', function () {
    $user = Usuario::factory()->create();

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'newpassword123',
        'password_confirmation' => 'newpassword123',
    ]);

    $response->assertSessionHasErrors('email');
});

/**
 * Pide el enlace de recuperación y devuelve el token que llegó por correo.
 */
function pedirEnlaceDeRecuperacion(Usuario $usuario): string
{
    Notification::fake();
    test()->post(route('password.email'), ['email' => $usuario->email]);

    return Notification::sent($usuario, ResetPassword::class)->sole()->token;
}

function restablecerCon(string $token, Usuario $usuario): TestResponse
{
    return test()->post(route('password.update'), [
        'token' => $token,
        'email' => $usuario->email,
        'password' => 'clave-nueva-123',
        'password_confirmation' => 'clave-nueva-123',
    ]);
}

test('the recovery token is stored hashed and the email says when it expires', function () {
    $usuario = Usuario::factory()->create();

    $token = pedirEnlaceDeRecuperacion($usuario);

    $guardado = DB::table('tokens_recuperacion')->where('email', $usuario->email)->value('token');
    $correo = Notification::sent($usuario, ResetPassword::class)->sole()->toMail($usuario);

    expect($guardado)->not->toBe($token)
        ->and(Hash::check($token, $guardado))->toBeTrue()
        ->and($correo->subject)->toBe('Restablece tu contraseña')
        ->and($correo->outroLines)->toContain('El enlace vence en 15 minutos y solo puede usarse una vez.');
});

test('a recovery link expires after 15 minutes', function () {
    $usuario = Usuario::factory()->create();
    $token = pedirEnlaceDeRecuperacion($usuario);

    $this->travel(16)->minutes();

    restablecerCon($token, $usuario)->assertSessionHasErrors(['email' => trans('passwords.token')]);
});

test('a recovery link cannot be used twice', function () {
    $usuario = Usuario::factory()->create();
    $token = pedirEnlaceDeRecuperacion($usuario);

    restablecerCon($token, $usuario)->assertSessionHasNoErrors();

    restablecerCon($token, $usuario)->assertSessionHasErrors(['email' => trans('passwords.token')]);
});
