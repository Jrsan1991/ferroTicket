<?php

namespace App\Http\Middleware;

use App\Models\AlertaSeguridad;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Plantilla raíz que se carga en la primera visita a la página.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determina la versión actual de los recursos estáticos.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define las propiedades que se comparten de forma predeterminada.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user()?->loadMissing('rol'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // El contador del menú para quien atiende alertas.
            'alertasNuevas' => fn (): ?int => $request->user()?->tienePermiso('alertas.ver')
                ? AlertaSeguridad::where('estado', AlertaSeguridad::NUEVA)->count()
                : null,
            'privacidad' => fn (): array => [
                'version' => config('lopdp.version'),
                'consentimientoPendiente' => $request->user() !== null && ! $request->user()->haAceptadoPolitica(),
            ],
        ];
    }
}
