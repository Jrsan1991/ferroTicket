<?php

namespace App\Http\Controllers;

use App\Models\AtractivoTuristico;
use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Viaje;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    /**
     * Muestra el panel principal con los indicadores del usuario autenticado.
     *
     * Los usuarios sin los permisos reservas.ver o boletos.ver solo ven cifras de sus propias reservas.
     */
    public function __invoke(Request $request): InertiaResponse
    {
        $usuario = $request->user();
        $veTodasReservas = $usuario->tienePermiso('reservas.ver');
        $veTodosBoletos = $usuario->tienePermiso('boletos.ver');
        $veIngresos = $usuario->tienePermiso('pagos.ver');

        $reservas = Reserva::query()
            ->unless($veTodasReservas, fn ($query) => $query->where('id_usuario', $usuario->id_usuario));

        $boletos = Boleto::query()
            ->unless($veTodosBoletos, fn ($query) => $query->whereRelation('reserva', 'id_usuario', $usuario->id_usuario));

        $proximosViajes = Viaje::query()
            ->where('estado_viaje', 'Programado')
            ->where('fecha_hora_salida', '>', now());

        return Inertia::render('Dashboard', [
            'alcanceGlobal' => $veTodasReservas,
            'indicadores' => [
                'reservasPendientes' => (clone $reservas)->where('estado_reserva', 'Pendiente')->count(),
                'reservasConfirmadas' => (clone $reservas)->where('estado_reserva', 'Confirmada')->count(),
                'boletosVigentes' => (clone $boletos)->where('estado_boleto', 'Emitido')->count(),
                'proximosViajes' => (clone $proximosViajes)->count(),
                'atractivosAcreditados' => AtractivoTuristico::acreditados()->count(),
                'ingresos' => $veIngresos
                    ? (float) Pago::where('estado_pago', 'Aprobado')->sum('monto')
                    : null,
            ],
            'proximosViajes' => (clone $proximosViajes)
                ->with('ruta')
                ->orderBy('fecha_hora_salida')
                ->limit(5)
                ->get(),
            'reservasRecientes' => (clone $reservas)
                ->with(['viaje.ruta', 'usuario'])
                ->latest()
                ->limit(5)
                ->get(),
        ]);
    }
}
