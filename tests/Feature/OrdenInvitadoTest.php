<?php

use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

/**
 * Orden de invitado con dos pasajeros en el viaje indicado.
 */
function ordenDeInvitado(Viaje $viaje): Reserva
{
    $respuesta = test()->actingAs(Usuario::factory()->conPermisos(['ventas.registrar'])->create())
        ->postJson(route('reservas.store'), ['id_viaje' => $viaje->id_viaje, 'pasajeros' => [datosPasajero(), datosPasajero(['nombre' => 'Luis'])]])
        ->assertCreated();

    $reserva = Reserva::findOrFail($respuesta->json('id_reserva'));
    $reserva->update(['id_usuario' => null]);
    auth()->logout();

    return $reserva;
}

/**
 * Envía los pasajeros que deben quedar en la orden a través del enlace firmado.
 *
 * @param  array<int, Pasajero>  $pasajeros
 * @param  array<string, mixed>  $cambios
 */
function corregirOrden(Reserva $reserva, array $pasajeros, array $cambios = []): TestResponse
{
    return test()->putJson($reserva->urlInvitado('ordenes.update'), [
        'pasajeros' => array_map(fn (Pasajero $pasajero): array => [
            'id_pasajero' => $pasajero->id_pasajero,
            'tipo_documento' => $pasajero->tipo_documento,
            'identificacion' => $pasajero->identificacion,
            'nombre' => $pasajero->nombre,
            'apellido' => $pasajero->apellido,
            'tipo_pasajero' => $pasajero->tipo_pasajero,
            ...$cambios,
        ], $pasajeros),
    ]);
}

it('shows the order only through its signed link', function () {
    $reserva = ordenDeInvitado(viajeEnVenta(10));

    $this->get($reserva->urlInvitado())
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('ordenes/Show')
            ->where('orden.codigo_reserva', $reserva->codigo_reserva)
            ->has('orden.pasajeros', 2)
            ->where('orden.pasajeros.0.asiento', 1)
            ->where('puedeCorregir', true));

    $this->get(route('ordenes.show', $reserva->codigo_reserva))->assertForbidden();
    $this->deleteJson(route('ordenes.destroy', $reserva->codigo_reserva))->assertForbidden();
});

it('does not open the order of an account, even with a valid signature', function () {
    $reserva = Reserva::factory()->create();

    $this->get($reserva->urlInvitado())->assertNotFound();
});

it('lets the guest remove a passenger before paying and recalculates the total', function () {
    $viaje = viajeEnVenta(10);
    $reserva = ordenDeInvitado($viaje);
    [$primero, $segundo] = $reserva->pasajeros()->orderBy('id_pasajero')->get();

    corregirOrden($reserva, [$primero], ['nombre' => 'Mariana'])->assertOk();

    expect($reserva->fresh())->cantidad_pasajeros->toBe(1)->monto_total->toBe('10.00')->tipo_orden->toBe('Individual')
        ->and($primero->fresh()->nombre)->toBe('Mariana')
        ->and($segundo->fresh())->toBeNull()
        ->and(Boleto::count())->toBe(1)
        ->and($viaje->fresh()->asientos_disponibles)->toBe(9);
});

it('lets the guest swap two identification numbers', function () {
    $reserva = ordenDeInvitado(viajeEnVenta(10));
    [$primero, $segundo] = $reserva->pasajeros()->orderBy('id_pasajero')->get();
    [$a, $b] = [$primero->identificacion, $segundo->identificacion];
    $primero->identificacion = $b;
    $segundo->identificacion = $a;

    corregirOrden($reserva, [$primero, $segundo])->assertOk();

    expect($reserva->pasajeros()->orderBy('id_pasajero')->pluck('identificacion')->all())->toBe([$b, $a]);
});

it('refuses passengers from another order', function () {
    $viaje = viajeEnVenta(10);
    $reserva = ordenDeInvitado($viaje);
    $ajeno = Pasajero::factory()->create();

    corregirOrden($reserva, [$ajeno])->assertJsonValidationErrors('pasajeros');

    expect($reserva->pasajeros()->count())->toBe(2);
});

it('refuses changes and cancellation once a payment was registered', function () {
    $reserva = ordenDeInvitado(viajeEnVenta(10));
    Pago::factory()->for($reserva, 'reserva')->create(['estado_pago' => 'Pendiente']);

    corregirOrden($reserva, $reserva->pasajeros->all())->assertJsonValidationErrors(['reserva' => 'Esta orden ya no admite cambios.']);
    $this->deleteJson($reserva->urlInvitado('ordenes.destroy'))->assertConflict();

    expect($reserva->fresh()->estado_reserva)->toBe('Pendiente');
});

it('lets the guest cancel an unpaid order and frees the seats', function () {
    $viaje = viajeEnVenta(10);
    $reserva = ordenDeInvitado($viaje);

    $this->deleteJson($reserva->urlInvitado('ordenes.destroy'))->assertOk();

    expect($reserva->fresh()->estado_reserva)->toBe('Cancelada')
        ->and($viaje->fresh()->asientos_disponibles)->toBe(10);
});

it('lets the owner of an account correct passengers, but nobody else', function () {
    $viaje = viajeEnVenta(10);
    $titular = Usuario::factory()->create();
    $this->actingAs($titular)->postJson(route('reservas.store'), [
        'id_viaje' => $viaje->id_viaje, 'pasajeros' => [datosPasajero(), datosPasajero()],
    ])->assertCreated();
    $reserva = Reserva::sole();
    $datos = ['pasajeros' => [[...datosPasajero(), 'id_pasajero' => $reserva->pasajeros()->value('id_pasajero')]]];

    $this->actingAs(Usuario::factory()->create())->putJson(route('reservas.pasajeros.update', $reserva), $datos)->assertForbidden();
    $this->actingAs($titular)->putJson(route('reservas.pasajeros.update', $reserva), $datos)->assertOk();

    expect($reserva->fresh())->cantidad_pasajeros->toBe(1)->monto_total->toBe('10.00');
});
