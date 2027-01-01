<?php

use App\Actions\Auditoria\SelloBitacora;
use App\Actions\Seguridad\DetectorAnomalias;
use App\Http\Middleware\EnsureUsuarioIsActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RegistrarOperacion;
use App\Http\Middleware\RequiereSegundoFactor;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // La pasarela de pagos no tiene sesión: su aviso se autentica con la firma que trae.
        $middleware->preventRequestForgery(except: ['webhooks/pagos']);

        // Al cambiar o restablecer la contraseña se cierran las demás sesiones de la cuenta.
        $middleware->authenticateSessions();

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // Va después de Inertia para que sus redirecciones se conviertan en 303 en PUT, PATCH y DELETE.
            EnsureUsuarioIsActive::class,
            RequiereSegundoFactor::class,
            RegistrarOperacion::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Una consulta directa contra la bitácora la frena la base de datos: queda la alerta.
        $exceptions->report(function (QueryException $excepcion): void {
            if (str_contains($excepcion->getMessage(), SelloBitacora::AVISO_INMUTABLE)) {
                app(DetectorAnomalias::class)->bitacoraAlterada('La base de datos rechazó un cambio directo sobre la bitácora.');
            }
        });
    })->create();
