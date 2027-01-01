<?php

namespace App\Http\Controllers;

use App\Actions\Reportes\IndicadoresEnVivo;
use App\Models\AtractivoTuristico;
use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Viaje;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DashboardController extends Controller
{
    /**
     * Muestra el panel principal con los indicadores del usuario autenticado.
     *
     * Los usuarios sin los permisos reservas.ver o boletos.ver solo ven cifras de sus propias reservas.
     * Quien puede ver los reportes recibe además el tablero ejecutivo, que se actualiza solo y
     * también se sirve como JSON.
     */
    public function __invoke(Request $request, IndicadoresEnVivo $indicadoresEnVivo): JsonResponse|InertiaResponse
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

        $periodo = $request->string('periodo')->value();

        if (! array_key_exists($periodo, IndicadoresEnVivo::PERIODOS)) {
            $periodo = IndicadoresEnVivo::PERIODO_INICIAL;
        }

        if ($request->expectsJson()) {
            abort_unless($usuario->tienePermiso('reportes.ver'), 403);

            return response()->json($indicadoresEnVivo($periodo));
        }

        // En funciones: la consulta periódica del tablero solo calcula lo que pide.
        return Inertia::render('Dashboard', [
            'alcanceGlobal' => $veTodasReservas,
            'indicadores' => fn (): array => [
                'reservasPendientes' => (clone $reservas)->where('estado_reserva', 'Pendiente')->count(),
                'reservasConfirmadas' => (clone $reservas)->where('estado_reserva', 'Confirmada')->count(),
                'boletosVigentes' => (clone $boletos)->where('estado_boleto', 'Emitido')->count(),
                'proximosViajes' => (clone $proximosViajes)->count(),
                'atractivosAutorizados' => AtractivoTuristico::autorizados()->count(),
                'ingresos' => $veIngresos
                    ? (float) Pago::where('estado_pago', 'Aprobado')->sum('monto')
                    : null,
            ],
            'proximosViajes' => fn () => (clone $proximosViajes)
                ->with('ruta')
                ->orderBy('fecha_hora_salida')
                ->limit(5)
                ->get(),
            'reservasRecientes' => fn () => (clone $reservas)
                ->with(['viaje.ruta', 'usuario'])
                ->latest()
                ->limit(5)
                ->get(),
            'tablero' => $usuario->tienePermiso('reportes.ver') ? fn (): array => $indicadoresEnVivo($periodo) : null,
        ]);
    }
}
