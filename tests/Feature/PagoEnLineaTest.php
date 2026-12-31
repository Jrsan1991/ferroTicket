<?php

use App\Actions\Pagos\PasarelaSimulada;
use App\Actions\Reservas\LiberarVencidas;
use App\Models\BitacoraAuditoria;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\TransaccionPago;
use App\Models\Usuario;
use App\Notifications\AvisoOrden;
use Database\Factories\PasajeroFactory;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
});

it('starts one payment for a held order and reuses it on a double click', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());

    $primero = iniciarPago($reserva)->assertCreated()->assertJsonPath('monto', '10.00');
    iniciarPago($reserva)->assertCreated()->assertJsonPath('referencia', $primero->json('referencia'));

    expect($primero->json('url_pago'))->toContain('pasarela-simulada/TRX-')->toContain('signature=')
        ->and(TransaccionPago::sole())->estado->toBe('Iniciada')->monto->toBe('10.00')
        ->and($reserva->fresh())->estado_reserva->toBe('Pendiente')->estado_cobro->toBe('EnCurso');
});

it('refuses to charge an expired order, releases its seat and offers choosing again', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenWebPendiente($viaje);
    $this->travel(Reserva::MINUTOS_EXPIRACION + 1)->minutes();

    iniciarPago($reserva)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cobro' => 'Elige tus asientos de nuevo']);

    expect($reserva->fresh())->estado_reserva->toBe('Cancelada')->motivo_cancelacion->toBe('Vencida')
        ->and($viaje->fresh()->asientos_disponibles)->toBe(10)
        ->and(TransaccionPago::count())->toBe(0);

    $this->get($reserva->urlInvitado())->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->where('compra.cancelacion.motivo', 'Vencida')
        ->where('compra.cancelacion.url_nueva_seleccion', route('compra.show', $viaje))
        ->where('compra.boletos', [])
        ->where('compra.cobro', null));
});

it('keeps the seats while a payment started near the deadline is in progress', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenWebPendiente($viaje);
    $this->travel(Reserva::MINUTOS_EXPIRACION - 5)->minutes();
    iniciarPago($reserva)->assertCreated();

    $this->travel(7)->minutes();
    app(LiberarVencidas::class)($viaje->id_viaje);

    expect($reserva->fresh()->estado_reserva)->toBe('Pendiente');
});

it('lets only the buyer pay an order that belongs to an account', function () {
    $viaje = viajeEnVenta();
    $comprador = Usuario::factory()->create();
    $this->actingAs($comprador)
        ->postJson(route('reservas.store'), ['id_viaje' => $viaje->id_viaje, 'pasajeros' => [datosPasajero()]])
        ->assertCreated();
    $reserva = Reserva::sole();
    $envio = ['fiscal' => ['tipo_identificacion' => 'ConsumidorFinal']];

    $this->actingAs(Usuario::factory()->create())->postJson(route('reservas.cobro', $reserva), $envio)->assertForbidden();
    $this->actingAs($comprador)->postJson(route('reservas.cobro', $reserva), $envio)->assertCreated();
});

it('requires the signed link to pay a guest order', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());

    $this->postJson(route('ordenes.cobro', $reserva), ['fiscal' => ['tipo_identificacion' => 'ConsumidorFinal']])
        ->assertForbidden();

    expect(TransaccionPago::count())->toBe(0);
});

it('asks to be identified above the final consumer limit and validates the tax id', function () {
    $viaje = viajeEnVenta();
    Tarifa::query()->update(['precio' => 60]);
    $reserva = ordenWebPendiente($viaje);

    iniciarPago($reserva)->assertUnprocessable()->assertJsonValidationErrors('fiscal.tipo_identificacion');
    iniciarPago($reserva, ['tipo_identificacion' => 'Ruc', 'identificacion' => '1234567890', 'razon_social' => 'Andes'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['fiscal.identificacion' => 'RUC']);
    iniciarPago($reserva, ['tipo_identificacion' => 'Ruc', 'identificacion' => PasajeroFactory::cedula().'001', 'razon_social' => 'Andes'])
        ->assertCreated();

    expect($reserva->fresh())->fiscal_tipo_identificacion->toBe('Ruc')->fiscal_razon_social->toBe('Andes');
});

it('never stores card data, even if it is sent', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());

    iniciarPago($reserva, extra: ['numero_tarjeta' => '4111111111111111', 'cvv' => '987'])->assertCreated();

    $guardado = json_encode([
        TransaccionPago::sole()->getAttributes(),
        $reserva->fresh()->getAttributes(),
        BitacoraAuditoria::pluck('valores_nuevos'),
    ]);

    expect($guardado)->not->toContain('4111111111111111');
});

it('confirms the sale when the gateway approves it with a bank authorization', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenWebPendiente($viaje);
    iniciarPago($reserva)->assertCreated();
    $transaccion = TransaccionPago::sole();

    avisarPago($transaccion, 'Aprobada')->assertOk()->assertJsonPath('estado', 'Aprobada');

    expect($reserva->fresh())->estado_reserva->toBe('Confirmada')->estado_cobro->toBe('Aprobado')
        ->and($transaccion->fresh()->token_autorizacion)->toStartWith('SIM-')
        ->and(Pago::sole())->estado_pago->toBe('Aprobado')->metodo_pago->toBe('Tarjeta')->referencia_transaccion->toBe($transaccion->referencia)
        ->and($reserva->boletos()->sole())->estado_boleto->toBe('Emitido')->firma->not->toBeNull()
        ->and($viaje->asientos()->where('estado', 'Vendido')->count())->toBe(1);
});

it('applies a repeated notification only once', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());
    iniciarPago($reserva)->assertCreated();
    $transaccion = TransaccionPago::sole();

    avisarPago($transaccion, 'Aprobada')->assertOk();
    avisarPago($transaccion, 'Aprobada')->assertOk();
    avisarPago($transaccion, 'Rechazada')->assertOk()->assertJsonPath('estado', 'Aprobada');

    expect(Pago::count())->toBe(1)
        ->and(Reembolso::count())->toBe(0)
        ->and($reserva->fresh()->estado_reserva)->toBe('Confirmada');
});

it('releases the seat when the bank rejects the payment', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenWebPendiente($viaje);
    iniciarPago($reserva)->assertCreated();

    avisarPago(TransaccionPago::sole(), 'Rechazada')->assertOk();

    expect($reserva->fresh())->estado_reserva->toBe('Cancelada')->motivo_cancelacion->toBe('PagoRechazado')->estado_cobro->toBe('Rechazado')
        ->and($viaje->fresh()->asientos_disponibles)->toBe(10)
        ->and(Pago::count())->toBe(0);
    Notification::assertSentOnDemand(AvisoOrden::class, fn (AvisoOrden $aviso) => $aviso->titulo === 'Pago rechazado');
});

it('keeps the order when the buyer leaves the gateway, so the payment can be retried', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());
    iniciarPago($reserva)->assertCreated();

    avisarPago(TransaccionPago::sole(), 'Abandonada')->assertOk();

    expect($reserva->fresh())->estado_reserva->toBe('Pendiente')->estado_cobro->toBe('SinIniciar');

    iniciarPago($reserva)->assertCreated();

    expect(TransaccionPago::count())->toBe(2);
});

it('rejects notifications that are not authentic', function (string $alteracion) {
    config(['pagos.secreto' => 'secreto-de-prueba']);
    $reserva = ordenWebPendiente(viajeEnVenta());
    iniciarPago($reserva)->assertCreated();
    ['cuerpo' => $cuerpo, 'cabeceras' => $cabeceras] = app(PasarelaSimulada::class)->firmar(TransaccionPago::sole(), 'Aprobada');

    if ($alteracion === 'cuerpo cambiado') {
        $cuerpo = str_replace('10.00', '0.01', $cuerpo);
    } elseif ($alteracion === 'aviso viejo') {
        $this->travel(10)->minutes();
    } else {
        // Firmada con el secreto correcto, pero sin código de autorización del banco.
        $cuerpo = json_encode([...json_decode($cuerpo, true), 'token_autorizacion' => null]);
        $cabeceras[PasarelaSimulada::CABECERA_FIRMA] = hash_hmac('sha256', $cabeceras[PasarelaSimulada::CABECERA_MARCA].'.'.$cuerpo, 'secreto-de-prueba');
    }

    entregarAviso($cuerpo, $cabeceras)->assertForbidden();

    expect($reserva->fresh()->estado_reserva)->toBe('Pendiente')
        ->and(Pago::count())->toBe(0);
})->with(['cuerpo cambiado', 'aviso viejo', 'sin autorización']);

it('does not lose a payment that arrives after the order expired', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenWebPendiente($viaje);
    iniciarPago($reserva)->assertCreated();
    $this->travel(90)->minutes();
    app(LiberarVencidas::class)($viaje->id_viaje);

    avisarPago(TransaccionPago::sole(), 'Aprobada')->assertOk();

    expect($reserva->fresh()->estado_reserva)->toBe('Cancelada')
        ->and(Pago::sole()->estado_pago)->toBe('Aprobado')
        ->and(Reembolso::sole())->estado->toBe('Pendiente')->monto->toBe('10.00');
});

it('blocks collecting at the counter while an online payment is in progress', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());
    iniciarPago($reserva)->assertCreated();

    $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
        ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 10, 'metodo_pago' => 'Efectivo'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['id_reserva' => 'pago en línea en curso']);
});

it('lets the test gateway page approve the payment and go back to the order', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());
    $url = iniciarPago($reserva)->json('url_pago');

    $this->get($url)->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('pasarela/Show')
        ->where('cobro.monto', '10.00')
        ->where('cobro.vigente', true));
    $this->post($url, ['resultado' => 'Aprobada'])->assertRedirect();

    expect($reserva->fresh()->estado_reserva)->toBe('Confirmada');
    $this->get(route('pasarela.show', TransaccionPago::sole()))->assertForbidden();
});

it('has no simulated gateway when none is configured or in production', function () {
    $reserva = ordenWebPendiente(viajeEnVenta());
    $url = iniciarPago($reserva)->json('url_pago');

    config(['pagos.pasarela' => null]);

    $this->get($url)->assertNotFound();
    iniciarPago($reserva)->assertUnprocessable()->assertJsonValidationErrors(['cobro' => 'no está disponible']);

    config(['pagos.pasarela' => 'simulada']);
    $this->app['env'] = 'production';

    expect(app(PasarelaSimulada::class)->disponible())->toBeFalse();
});
