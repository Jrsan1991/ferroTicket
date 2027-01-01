<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Middleware\RequiereSegundoFactor;
use App\Models\BitacoraAuditoria;
use App\Models\IntentoAcceso;
use App\Models\Usuario;
use Carbon\CarbonInterface;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Events\PasskeyVerified;
use Laravel\Passkeys\Passkeys;
use Symfony\Component\HttpFoundation\Response;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Registra cualquier servicio de la aplicación.
     */
    public function register(): void
    {
        //
    }

    /**
     * Inicializa cualquier servicio de la aplicación.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        // El bloqueo va primero: debe poder rechazar un código antes de que se dé por verificado.
        $this->configureLockout();
        $this->configureSecondFactor();
        $this->configureAudit();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configura las acciones de Fortify.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);
    }

    /**
     * Impide que las cuentas desactivadas o bloqueadas inicien sesión con contraseña o con passkey.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?Usuario {
            $email = (string) $request->input(Fortify::username());
            $usuario = Usuario::where(Fortify::username(), $email)->first();
            $password = (string) $request->input('password');

            // Se comprueba antes que la contraseña para no confirmar si era la correcta.
            if (IntentoAcceso::bloqueadoHasta($email) !== null) {
                $this->registrarFallo($request, $email, $usuario, IntentoAcceso::MOTIVO_BLOQUEADA);
            }

            if (! $usuario || ! Hash::check($password, $usuario->password)) {
                $this->registrarFallo($request, $email, $usuario, 'Credenciales incorrectas');

                return null;
            }

            // El motivo del rechazo solo se revela a quien conoce la contraseña.
            if (! $usuario->activo) {
                $this->registrarFallo($request, $email, $usuario, 'Cuenta desactivada');

                throw ValidationException::withMessages([
                    Fortify::username() => 'Tu cuenta está desactivada. Comunícate con un administrador.',
                ]);
            }

            if (config('hashing.rehash_on_login', true)) {
                Auth::getProvider()->rehashPasswordIfRequired($usuario, ['password' => $password]);
            }

            return $usuario;
        });

        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $usuario): bool {
            if (! $usuario instanceof Usuario || ! $usuario->activo) {
                return false;
            }

            if (IntentoAcceso::bloqueadoHasta($usuario->email) !== null) {
                $this->registrarFallo($request, $usuario->email, $usuario, IntentoAcceso::MOTIVO_BLOQUEADA);
            }

            return true;
        });
    }

    /**
     * Lleva la cuenta de intentos para bloquear el acceso tras varios fallos seguidos.
     */
    private function configureLockout(): void
    {
        Event::listen(function (TwoFactorAuthenticationFailed $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            $hasta = IntentoAcceso::registrarFallo($usuario->email, $usuario, request(), 'Código de autenticación incorrecto');

            if ($hasta !== null) {
                $this->abandonarDesafio(request(), $hasta);
            }
        });

        Event::listen(function (ValidTwoFactorAuthenticationCodeProvided $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            $hasta = IntentoAcceso::bloqueadoHasta($usuario->email);

            if ($hasta !== null) {
                $this->abandonarDesafio(request(), $hasta);
            }
        });

        // Restablecer la clave por correo demuestra quién es el dueño y levanta el bloqueo.
        Event::listen(function (PasswordReset $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            IntentoAcceso::registrarExito($usuario, request(), 'Contraseña restablecida');
        });
    }

    /**
     * Da por cumplido el segundo factor a quien ya usó su app autenticadora o una passkey,
     * y anota el acceso como correcto solo cuando está completo.
     */
    private function configureSecondFactor(): void
    {
        Event::listen(function (ValidTwoFactorAuthenticationCodeProvided $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            request()->session()->put(RequiereSegundoFactor::CLAVE_SESION, $usuario->id_usuario);
        });

        // PasskeyVerified se emite antes de autorizar el acceso, así que solo cuenta si termina en sesión iniciada.
        Event::listen(function (PasskeyVerified $event): void {
            request()->attributes->set('passkey_verificada', $event->user->getAuthIdentifier());
        });

        Event::listen(function (Login $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            if (request()->attributes->get('passkey_verificada') === $usuario->id_usuario) {
                session()->put(RequiereSegundoFactor::CLAVE_SESION, $usuario->id_usuario);
            }

            // Recuperar la sesión con "recordarme" no es un intento de acceso.
            if (Auth::guard($event->guard)->viaRemember()) {
                return;
            }

            // Con el segundo factor pendiente el acceso no está completo: se anota al confirmarlo.
            if (! $usuario->requiereSegundoFactor() || session(RequiereSegundoFactor::CLAVE_SESION) === $usuario->id_usuario) {
                IntentoAcceso::registrarExito($usuario, request());
            }
        });
    }

    /**
     * Las salidas y las altas van a la bitácora; las entradas, con cada intento de acceso.
     */
    private function configureAudit(): void
    {
        Event::listen(function (Logout $event): void {
            if ($event->user !== null) {
                BitacoraAuditoria::registrarEvento('Cierre de sesión', 'Sesion', [], idUsuario: (int) $event->user->getAuthIdentifier());
            }
        });

        Event::listen(function (Registered $event): void {
            /** @var Usuario $usuario */
            $usuario = $event->user;

            BitacoraAuditoria::registrarEvento('Registro de cuenta', 'Usuario', [], $usuario->id_usuario, $usuario->id_usuario);
        });
    }

    /**
     * Anota el intento fallido y, si la cuenta queda o ya estaba bloqueada, responde con el tiempo de espera.
     */
    private function registrarFallo(Request $request, string $email, ?Usuario $usuario, string $motivo): void
    {
        $hasta = IntentoAcceso::registrarFallo($email, $usuario, $request, $motivo);

        if ($hasta !== null) {
            $request->session()->flash('bloqueadoHasta', $hasta->toIso8601String());

            throw ValidationException::withMessages([Fortify::username() => IntentoAcceso::mensajeBloqueo($hasta)]);
        }
    }

    /**
     * Descarta el desafío de dos factores pendiente y devuelve al inicio de sesión.
     */
    private function abandonarDesafio(Request $request, CarbonInterface $hasta): never
    {
        $request->session()->forget(['login.id', 'login.remember']);
        $request->session()->flash('bloqueadoHasta', $hasta->toIso8601String());

        throw ValidationException::withMessages([Fortify::username() => IntentoAcceso::mensajeBloqueo($hasta)])
            ->redirectTo(route('login'));
    }

    /**
     * Configura las vistas de Fortify.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'status' => $request->session()->get('status'),
            'bloqueadoHasta' => $request->session()->get('bloqueadoHasta'),
        ]));

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::registerView(fn () => Inertia::render('auth/Register', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configura la limitación de frecuencia de solicitudes.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey)->response(
                fn (Request $request, array $headers): Response => $this->demasiadosIntentos($request, $headers),
            );
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
    }

    /**
     * Desde la web responde con un error en el formulario: Inertia mostraría un 429 en una ventana emergente.
     *
     * @param  array<string, int|string>  $headers
     */
    private function demasiadosIntentos(Request $request, array $headers): Response
    {
        if (! $request->header('X-Inertia')) {
            return response('Too Many Attempts.', 429, $headers);
        }

        $hasta = IntentoAcceso::bloqueadoHasta((string) $request->input(Fortify::username()));

        if ($hasta !== null) {
            $request->session()->flash('bloqueadoHasta', $hasta->toIso8601String());
        }

        return back()->withErrors([
            Fortify::username() => $hasta !== null
                ? IntentoAcceso::mensajeBloqueo($hasta)
                : trans('auth.throttle', ['seconds' => $headers['Retry-After'] ?? 60]),
        ]);
    }
}
