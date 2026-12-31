<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequiereSegundoFactor;
use App\Models\IntentoAcceso;
use App\Models\TokenMfa;
use App\Notifications\CodigoVerificacion;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Throwable;

class SegundoFactorController extends Controller
{
    /**
     * Muestra el ingreso del código y envía uno si no hay ninguno vigente.
     */
    public function show(Request $request): InertiaResponse|RedirectResponse
    {
        $usuario = $request->user();

        if (! $usuario->requiereSegundoFactor()
            || $request->session()->get(RequiereSegundoFactor::CLAVE_SESION) === $usuario->id_usuario) {
            return redirect()->intended(route('dashboard'));
        }

        $hasta = IntentoAcceso::bloqueadoHasta($usuario->email);

        if ($hasta !== null) {
            return $this->cerrarPorBloqueo($request, $hasta);
        }

        $token = TokenMfa::ultimoDe($usuario);

        if ($token === null || $token->usado_en !== null || $token->expira_en->isPast()) {
            $token = $this->enviarCodigo($request);
        }

        return Inertia::render('auth/SegundoFactor', [
            'correo' => Str::mask($usuario->email, '*', 1, max((int) strpos($usuario->email, '@') - 1, 0)),
            'expiraEn' => $token?->expira_en->toIso8601String(),
            'reenvioEn' => $token?->created_at->addSeconds((int) config('auth.mfa.reenvio_segundos'))->toIso8601String(),
        ]);
    }

    /**
     * Verifica el código ingresado.
     */
    public function store(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        abort_unless($usuario->requiereSegundoFactor(), 403);

        $hasta = IntentoAcceso::bloqueadoHasta($usuario->email);

        if ($hasta !== null) {
            return $this->cerrarPorBloqueo($request, $hasta);
        }

        $data = $request->validate(['codigo' => ['required', 'digits:6']]);

        $token = TokenMfa::ultimoDe($usuario);
        $motivo = $token === null ? 'Solicita un código nuevo.' : $token->motivoRechazo();

        if ($motivo === null && ! $token->consumir($data['codigo'])) {
            $motivo = 'El código no es correcto.';
            $hasta = IntentoAcceso::registrarFallo($usuario->email, $usuario, $request, 'Código de segundo factor incorrecto');

            if ($hasta !== null) {
                return $this->cerrarPorBloqueo($request, $hasta);
            }
        }

        if ($motivo !== null) {
            throw ValidationException::withMessages(['codigo' => $motivo]);
        }

        $request->session()->regenerate();
        $request->session()->put(RequiereSegundoFactor::CLAVE_SESION, $usuario->id_usuario);
        IntentoAcceso::registrarExito($usuario, $request);

        return redirect()->intended(route('dashboard'));
    }

    /**
     * Envía un código nuevo, respetando el tiempo de espera entre envíos.
     */
    public function reenviar(Request $request): RedirectResponse
    {
        abort_unless($request->user()->requiereSegundoFactor(), 403);

        $disponibleEn = TokenMfa::ultimoDe($request->user())
            ?->created_at->addSeconds((int) config('auth.mfa.reenvio_segundos'));

        if ($disponibleEn?->isFuture()) {
            $segundos = (int) ceil(now()->diffInSeconds($disponibleEn));

            throw ValidationException::withMessages(['codigo' => "Espera {$segundos} segundos para pedir otro código."]);
        }

        if ($this->enviarCodigo($request) !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Te enviamos un código nuevo.']);
        }

        return back();
    }

    /**
     * Cierra la sesión pendiente de una cuenta bloqueada y explica cuánto debe esperar.
     */
    protected function cerrarPorBloqueo(Request $request, CarbonInterface $hasta): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('bloqueadoHasta', $hasta->toIso8601String());

        return redirect()->route('login')->withErrors(['email' => IntentoAcceso::mensajeBloqueo($hasta)]);
    }

    /**
     * Emite un código y lo envía por correo. Si el envío falla, lo descarta y avisa al usuario.
     */
    protected function enviarCodigo(Request $request): ?TokenMfa
    {
        [$token, $codigo] = TokenMfa::emitirPara($request->user(), $request->ip());

        try {
            $request->user()->notify(new CodigoVerificacion($codigo, (int) config('auth.mfa.expira_minutos')));
        } catch (Throwable $excepcion) {
            report($excepcion);
            $token->delete();
            Inertia::flash('toast', ['type' => 'error', 'message' => 'No pudimos enviar el código. Inténtalo de nuevo en unos minutos.']);

            return null;
        }

        return $token;
    }
}
