<?php

namespace App\Http\Controllers;

use App\Models\FacturaElectronica;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Tarifa;
use App\Models\TransaccionPago;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Panel financiero: cobros en línea, su cuadre con los pagos, devoluciones y facturas sin autorizar.
 */
class ConciliacionController extends Controller
{
    public function __invoke(Request $request): JsonResponse|InertiaResponse
    {
        Gate::authorize('viewAny', Reembolso::class);

        $filtros = array_filter($request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'cobro' => ['nullable', Rule::in(['Iniciada', 'Aprobada', 'Rechazada', 'Abandonada'])],
            'devolucion' => ['nullable', Rule::in(['Pendiente', 'Procesado', 'Rechazado'])],
            'buscar' => ['nullable', 'string', 'max:80'],
        ]));

        $datos = [
            'filtros' => (object) $filtros,
            'resumen' => $this->resumen($filtros),
            'transacciones' => $this->transacciones($filtros),
            'reembolsos' => $this->reembolsos($filtros),
            'facturas' => $this->facturasSinAutorizar(),
        ];

        if ($request->expectsJson()) {
            return response()->json($datos);
        }

        $usuario = $request->user();

        return Inertia::render('conciliacion/Index', [
            ...$datos,
            'permisos' => [
                'solicitar' => $usuario->can('create', Reembolso::class),
                'autorizar' => $usuario->can('resolver', Reembolso::class),
                'reintentar' => $usuario->tienePermiso('pagos.editar'),
            ],
        ]);
    }

    /**
     * Totales del periodo filtrado.
     *
     * @param  array<string, string>  $filtros
     * @return array{cobrado_en_linea: string, cobrado_en_caja: string, devuelto: string, por_devolver: string}
     */
    protected function resumen(array $filtros): array
    {
        $sumar = fn (Builder $query, string $columna): string => number_format((float) $query->sum($columna), 2, '.', '');
        $aprobados = Pago::query()->where('estado_pago', 'Aprobado');

        return [
            'cobrado_en_linea' => $sumar($this->enPeriodo(
                (clone $aprobados)->whereIn('id_pago', TransaccionPago::query()->whereNotNull('id_pago')->select('id_pago')),
                $filtros,
                'fecha_pago',
            ), 'monto'),
            'cobrado_en_caja' => $sumar($this->enPeriodo(
                (clone $aprobados)->whereNotIn('id_pago', TransaccionPago::query()->whereNotNull('id_pago')->select('id_pago')),
                $filtros,
                'fecha_pago',
            ), 'monto'),
            'devuelto' => $sumar($this->enPeriodo(
                Reembolso::query()->where('estado', Reembolso::PROCESADO),
                $filtros,
                'resuelto_en',
            ), 'monto'),
            'por_devolver' => $sumar(Reembolso::query()->where('estado', Reembolso::PENDIENTE), 'monto'),
        ];
    }

    /**
     * @param  array<string, string>  $filtros
     * @return array<int, array<string, mixed>>
     */
    protected function transacciones(array $filtros): array
    {
        $consulta = TransaccionPago::query()
            ->with(['pago', 'reserva.factura', 'reserva.reembolsos'])
            ->when($filtros['cobro'] ?? null, fn (Builder $query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['buscar'] ?? null, fn (Builder $query, string $texto) => $query->where(fn (Builder $o) => $o
                ->where('referencia', 'like', "%{$texto}%")
                ->orWhere('token_autorizacion', 'like', "%{$texto}%")
                ->orWhereRelation('reserva', 'codigo_reserva', 'like', "%{$texto}%")));

        return $this->enPeriodo($consulta, $filtros, 'created_at')
            ->latest('id_transaccion')
            ->limit(200)
            ->get()
            ->map(fn (TransaccionPago $transaccion): array => [
                'id_transaccion' => $transaccion->id_transaccion,
                'referencia' => $transaccion->referencia,
                'autorizacion' => $transaccion->token_autorizacion,
                'codigo_reserva' => $transaccion->reserva->codigo_reserva,
                'id_reserva' => $transaccion->id_reserva,
                'monto' => $transaccion->monto,
                'estado' => $transaccion->estado,
                'fecha' => $transaccion->created_at?->toIso8601String(),
                'factura' => $transaccion->reserva->factura?->estado,
                'cuadre' => $this->cuadre($transaccion),
            ])
            ->all();
    }

    /**
     * Si un cobro aprobado cuadra con su pago y con lo que pasó con la orden.
     */
    protected function cuadre(TransaccionPago $transaccion): ?string
    {
        if ($transaccion->estado !== TransaccionPago::APROBADA) {
            return null;
        }

        $pago = $transaccion->pago;

        if ($pago === null || Tarifa::aCentesimas($pago->monto) !== Tarifa::aCentesimas($transaccion->monto)) {
            return 'Revisar';
        }

        $devoluciones = $transaccion->reserva->reembolsos
            ->where('id_transaccion', $transaccion->id_transaccion)
            ->where('estado', '!=', Reembolso::RECHAZADO);

        $devuelto = $devoluciones->sum(fn (Reembolso $reembolso): int => Tarifa::aCentesimas($reembolso->monto));

        return match (true) {
            $devoluciones->contains('estado', Reembolso::PENDIENTE) => 'Por devolver',
            $devuelto >= Tarifa::aCentesimas($transaccion->monto) => 'Devuelto',
            $devuelto > 0 => 'Devuelto en parte',
            $transaccion->reserva->estado_reserva === 'Confirmada' => 'Conciliado',
            default => 'Revisar',
        };
    }

    /**
     * @param  array<string, string>  $filtros
     * @return array<int, array<string, mixed>>
     */
    protected function reembolsos(array $filtros): array
    {
        $consulta = Reembolso::query()
            ->with(['reserva', 'transaccion', 'resolutor'])
            ->when($filtros['devolucion'] ?? null, fn (Builder $query, string $estado) => $query->where('estado', $estado))
            ->when($filtros['buscar'] ?? null, fn (Builder $query, string $texto) => $query->where(fn (Builder $o) => $o
                ->where('referencia', 'like', "%{$texto}%")
                ->orWhereRelation('transaccion', 'referencia', 'like', "%{$texto}%")
                ->orWhereRelation('reserva', 'codigo_reserva', 'like', "%{$texto}%")));

        return $this->enPeriodo($consulta, $filtros, 'created_at')
            ->latest('id_reembolso')
            ->limit(200)
            ->get()
            ->map(fn (Reembolso $reembolso): array => [
                'id_reembolso' => $reembolso->id_reembolso,
                'codigo_reserva' => $reembolso->reserva->codigo_reserva,
                'id_reserva' => $reembolso->id_reserva,
                'monto' => $reembolso->monto,
                'motivo' => $reembolso->motivo,
                'estado' => $reembolso->estado,
                'en_linea' => $reembolso->id_transaccion !== null,
                'cobro' => $reembolso->transaccion?->referencia,
                'referencia' => $reembolso->referencia,
                'resuelto_por' => $reembolso->resolutor?->name,
                'fecha' => $reembolso->created_at?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Facturas en cola o rechazadas, sin importar el periodo: siempre requieren atención.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function facturasSinAutorizar(): array
    {
        return FacturaElectronica::query()
            ->with('reserva')
            ->where('estado', '!=', FacturaElectronica::AUTORIZADA)
            ->latest('id_factura')
            ->limit(100)
            ->get()
            ->map(fn (FacturaElectronica $factura): array => [
                'id_factura' => $factura->id_factura,
                'numero' => $factura->numero(),
                'codigo_reserva' => $factura->reserva->codigo_reserva,
                'estado' => $factura->estado,
                'intentos' => $factura->intentos,
                'mensaje' => $factura->mensaje,
                'importe_total' => $factura->importe_total,
                'proximo_intento_en' => $factura->proximo_intento_en?->toIso8601String(),
            ])
            ->all();
    }

    /**
     * Limita por las fechas filtradas, que son días de Ecuador.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $filtros
     * @return Builder<TModel>
     */
    protected function enPeriodo(Builder $query, array $filtros, string $columna): Builder
    {
        $zona = config('ferrocarril.zona_horaria');

        return $query
            ->when($filtros['desde'] ?? null, fn (Builder $q, string $dia) => $q
                ->where($columna, '>=', CarbonImmutable::parse($dia, $zona)->startOfDay()->utc()))
            ->when($filtros['hasta'] ?? null, fn (Builder $q, string $dia) => $q
                ->where($columna, '<=', CarbonImmutable::parse($dia, $zona)->endOfDay()->utc()));
    }
}
