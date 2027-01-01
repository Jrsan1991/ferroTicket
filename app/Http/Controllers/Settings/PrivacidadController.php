<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\BitacoraAuditoria;
use App\Models\IntentoAcceso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacidadController extends Controller
{
    /**
     * Muestra la política de datos, las aceptaciones registradas y las opciones sobre los datos propios.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Privacidad', [
            'consentimientos' => $request->user()
                ->consentimientos()
                ->latest('aceptado_en')
                ->get(['id_consentimiento', 'version', 'aceptado_en']),
        ]);
    }

    /**
     * Descarga una copia de los datos personales de la cuenta (derechos de acceso y portabilidad).
     */
    public function exportar(Request $request): JsonResponse
    {
        $usuario = $request->user()->fresh();

        $datos = [
            'generado_en' => now()->toIso8601String(),
            'cuenta' => $usuario->attributesToArray(),
            'rol' => $usuario->rol->nombre,
            'consentimientos' => $usuario->consentimientos()->get(['version', 'direccion_ip', 'user_agent', 'aceptado_en']),
            'reservas' => $usuario->reservas()->with(['viaje.ruta', 'pasajeros', 'boletos', 'pagos'])->get(),
            'notificaciones' => $usuario->notificaciones()->get(),
            'accesos' => IntentoAcceso::where('id_usuario', $usuario->id_usuario)
                ->latest('id_intento')
                ->get(['exitoso', 'motivo', 'direccion_ip', 'user_agent', 'created_at']),
        ];

        BitacoraAuditoria::registrarEvento('Exportar', 'DatosPersonales', [], $usuario->id_usuario);

        return response()->json(
            $datos,
            headers: ['Content-Disposition' => 'attachment; filename="mis-datos.json"'],
            options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
        );
    }
}
