<?php

use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\TransaccionPago;
use App\Models\Usuario;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    $this->finanzas = Usuario::factory()->conPermisos(['pagos.ver', 'pagos.editar'])->create();
    $this->autoriza = Usuario::factory()->conPermisos(['pagos.ver', 'pagos.reembolsar'])->create();
});

it('asks to return the money of an online payment when a paid order is cancelled', function () {
    $reserva = ordenPagada();

    $reserva->cancelar();

    expect(Reembolso::sole())
        ->estado->toBe('Pendiente')
        ->monto->toBe('10.00')
        ->id_transaccion->toBe(TransaccionPago::sole()->id_transaccion);
});

it('accepts refund requests only up to what is still returnable', function () {
    $reserva = ordenPagada();
    $pedir = fn (float $monto) => $this->actingAs($this->finanzas)->postJson(route('reembolsos.store'), [
        'codigo_reserva' => $reserva->codigo_reserva,
        'monto' => $monto,
        'motivo' => 'Cobro duplicado',
    ]);

    $pedir(10.01)->assertUnprocessable()->assertJsonValidationErrors('monto');
    $pedir(4)->assertCreated()->assertJsonPath('0.estado', 'Pendiente');
    $pedir(6.01)->assertUnprocessable();

    expect((float) Reembolso::sum('monto'))->toBe(4.0);
});

it('separates who requests a refund from who authorizes it', function () {
    $reserva = ordenPagada();
    [$reembolso] = Reembolso::solicitar($reserva, 'Cambio de planes');

    $this->actingAs($this->autoriza)
        ->postJson(route('reembolsos.store'), ['codigo_reserva' => $reserva->codigo_reserva, 'monto' => 1, 'motivo' => 'x'])
        ->assertForbidden();
    $this->actingAs($this->finanzas)
        ->putJson(route('reembolsos.update', $reembolso), ['aprobar' => true])
        ->assertForbidden();

    expect($reembolso->fresh()->estado)->toBe('Pendiente');
});

it('returns an online payment through the gateway, only once', function () {
    [$reembolso] = Reembolso::solicitar(ordenPagada(), 'Cambio de planes');
    $autorizar = fn () => $this->actingAs($this->autoriza)->putJson(route('reembolsos.update', $reembolso), ['aprobar' => true]);

    $autorizar()->assertOk()->assertJsonPath('estado', 'Procesado');
    $autorizar()->assertUnprocessable()->assertJsonValidationErrors('reembolso');

    expect($reembolso->fresh())->referencia->toStartWith('SIM-DEV-')->resuelto_por->toBe($this->autoriza->id_usuario);
});

it('asks for the receipt when the money is returned by hand', function () {
    $this->actingAs(Usuario::factory()->conPermisos(['ventas.registrar'])->create())
        ->postJson(route('ventas.store'), [
            'id_viaje' => viajeEnVenta()->id_viaje,
            'pasajeros' => [datosPasajero()],
            'metodo_pago' => 'Efectivo',
            'caja' => 'Caja 1',
        ])
        ->assertCreated();
    [$reembolso] = Reembolso::solicitar(Reserva::sole(), 'Devolución en caja');
    $enviar = fn (array $datos) => $this->actingAs($this->autoriza)->putJson(route('reembolsos.update', $reembolso), $datos);

    expect($reembolso->id_transaccion)->toBeNull();
    $enviar(['aprobar' => true])->assertUnprocessable()->assertJsonValidationErrors('referencia');
    $enviar(['aprobar' => true, 'referencia' => 'EGR-001'])->assertOk()->assertJsonPath('referencia', 'EGR-001');
});

it('frees the amount again when a refund is rejected', function () {
    $reserva = ordenPagada();
    [$reembolso] = Reembolso::solicitar($reserva, 'Cambio de planes');

    $this->actingAs($this->autoriza)
        ->putJson(route('reembolsos.update', $reembolso), ['aprobar' => false, 'observacion' => 'Fuera de plazo'])
        ->assertOk()
        ->assertJsonPath('estado', 'Rechazado');

    expect($reserva->fresh()->montoReembolsable())->toBe(10.0);
});

it('tells a partial refund apart from a full one', function () {
    [$reembolso] = Reembolso::solicitar(ordenPagada(), 'Cortesía', 4);
    $this->actingAs($this->autoriza)->putJson(route('reembolsos.update', $reembolso), ['aprobar' => true])->assertOk();

    $this->actingAs($this->finanzas)->getJson(route('conciliacion.index'))
        ->assertJsonPath('transacciones.0.cuadre', 'Devuelto en parte')
        ->assertJsonPath('resumen.devuelto', '4.00');
});

it('reconciles the online payments against the orders', function () {
    $reserva = ordenPagada();
    $panel = fn (array $filtros = []) => $this->actingAs($this->finanzas)->getJson(route('conciliacion.index', $filtros))->assertOk();

    $panel()
        ->assertJsonPath('transacciones.0.cuadre', 'Conciliado')
        ->assertJsonPath('resumen.cobrado_en_linea', '10.00')
        ->assertJsonPath('resumen.por_devolver', '0.00');

    $reserva->cancelar();

    $panel()
        ->assertJsonPath('transacciones.0.cuadre', 'Por devolver')
        ->assertJsonPath('resumen.por_devolver', '10.00')
        ->assertJsonCount(1, 'reembolsos');
    $panel(['devolucion' => 'Procesado'])->assertJsonCount(0, 'reembolsos');
    $panel(['buscar' => 'no-existe'])->assertJsonCount(0, 'transacciones');
});

it('shows each role what it can do in the reconciliation panel', function () {
    $this->actingAs($this->finanzas)->get(route('conciliacion.index'))
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('conciliacion/Index')
            ->where('permisos.solicitar', true)
            ->where('permisos.autorizar', false));

    $this->actingAs(Usuario::factory()->create())->get(route('conciliacion.index'))->assertForbidden();
});
