<?php

use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Usuario;
use Illuminate\Console\Scheduling\Schedule;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->freezeTime());

it('holds the chosen seats for ten minutes and shows the countdown', function () {
    $viaje = viajeEnVenta(10);
    $asientos = asientosLibres($viaje, 2);

    $this->from(route('compra.show', $viaje))
        ->post(route('compra.bloquear', $viaje), ['asientos' => $asientos])
        ->assertRedirect(route('compra.show', $viaje));

    expect(ReservaTemporal::pluck('id_asiento')->all())->toEqualCanonicalizing($asientos)
        ->and(ReservaTemporal::first()->expira_en->timestamp)->toBe(now()->addMinutes(10)->timestamp);

    $this->get(route('compra.show', $viaje))->assertInertia(fn (AssertableInertia $page) => $page
        ->component('compra/Show')
        ->where('bloqueo.segundos', 600)
        ->has('bloqueo.asientos', 2)
        ->where('vagones.0.asientos.0.estado', 'Seleccionado')
        ->where('vagones.0.asientos.2.estado', 'Libre'));

    // Otro comprador los ve bloqueados.
    $this->flushSession();
    $this->get(route('compra.show', $viaje))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('bloqueo', null)
        ->where('vagones.0.asientos.0.estado', 'Bloqueado'));
});

it('refuses seats that another buyer holds or already bought', function () {
    $viaje = viajeEnVenta(10);
    [$retenido, $libre] = asientosLibres($viaje, 2);
    ReservaTemporal::factory()->create(['id_viaje' => $viaje->id_viaje, 'id_asiento' => $retenido]);

    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => [$retenido, $libre]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('asientos');

    expect(ReservaTemporal::count())->toBe(1);
});

it('does not hold seats that belong to another trip', function () {
    $viaje = viajeEnVenta(5);
    $ajeno = asientosLibres(viajeEnVenta(5), 1);

    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => $ajeno])->assertUnprocessable();

    expect(ReservaTemporal::count())->toBe(0);
});

it('releases the seats once the hold expires', function () {
    $viaje = viajeEnVenta(2);
    $asientos = asientosLibres($viaje, 2);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => $asientos])->assertCreated();

    $this->flushSession();
    $this->travel(9)->minutes();
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => $asientos])->assertUnprocessable();

    $this->travel(2)->minutes();
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => $asientos])->assertCreated();
});

it('keeps the original deadline when the buyer changes seats', function () {
    $viaje = viajeEnVenta(10);
    [$primero, $segundo] = asientosLibres($viaje, 2);
    $limite = now()->addMinutes(10)->timestamp;
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => [$primero]])->assertCreated();

    $this->travel(5)->minutes();
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => [$segundo]])
        ->assertCreated()
        ->assertJsonPath('segundos', 300);

    expect(ReservaTemporal::sole()->id_asiento)->toBe($segundo)
        ->and(ReservaTemporal::sole()->expira_en->timestamp)->toBe($limite);
});

it('lets the buyer release the seats', function () {
    $viaje = viajeEnVenta(10);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 2)])->assertCreated();

    $this->deleteJson(route('compra.liberar', $viaje))->assertNoContent();

    expect(ReservaTemporal::count())->toBe(0);
});

it('limits how many seats one address can hold at the same time', function () {
    config(['ferrocarril.max_bloqueos_por_ip' => 2]);
    $viaje = viajeEnVenta(10);
    [$primero, $segundo, $tercero] = asientosLibres($viaje, 3);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => [$primero, $segundo]])->assertCreated();

    $this->flushSession();
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => [$tercero]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('asientos');
});

it('does not allow more seats than passengers per order', function () {
    $viaje = viajeEnVenta(20);

    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 11)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('asientos');
});

it('does not hold seats on a trip that is not on sale', function () {
    $viaje = viajeEnVenta(5, ['estado_viaje' => 'Suspendido']);

    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 1)])->assertUnprocessable();
    $this->get(route('compra.show', $viaje))->assertRedirect(route('home'));
});

it('keeps held seats out of the automatic assignment', function () {
    $viaje = viajeEnVenta(2);
    [$retenido, $libre] = asientosLibres($viaje, 2);
    ReservaTemporal::factory()->create(['id_viaje' => $viaje->id_viaje, 'id_asiento' => $retenido]);
    $reservar = fn () => $this->actingAs(Usuario::factory()->create())
        ->postJson(route('reservas.store'), ['id_viaje' => $viaje->id_viaje, 'pasajeros' => [datosPasajero()]]);

    $reservar()->assertCreated();
    expect($viaje->asientos()->whereNotNull('id_boleto')->sole()->id_asiento)->toBe($libre);

    $reservar()->assertUnprocessable()->assertJsonValidationErrors(['pasajeros' => 'Solo quedan 0 asientos disponibles.']);
});

it('cancels unpaid reservations past their deadline and keeps those with money', function () {
    $viaje = viajeEnVenta(10);
    $crear = function () use ($viaje) {
        $reserva = Reserva::factory()->expirada()->for($viaje, 'viaje')->create();
        Boleto::factory()->for($reserva, 'reserva')->create();

        return $reserva;
    };
    $sinPago = $crear();
    $conPagoPorVerificar = $crear();
    Pago::factory()->for($conPagoPorVerificar, 'reserva')->create(['estado_pago' => 'Pendiente']);
    $conPagoRechazado = $crear();
    Pago::factory()->for($conPagoRechazado, 'reserva')->create(['estado_pago' => 'Rechazado']);
    ReservaTemporal::factory()->vencida()->create(['id_viaje' => $viaje->id_viaje]);

    $this->artisan('reservas:liberar-vencidas')->assertSuccessful();

    expect($sinPago->fresh()->estado_reserva)->toBe('Cancelada')
        ->and($conPagoRechazado->fresh()->estado_reserva)->toBe('Cancelada')
        ->and($conPagoPorVerificar->fresh()->estado_reserva)->toBe('Pendiente')
        ->and($viaje->fresh()->asientos_disponibles)->toBe(9)
        ->and(ReservaTemporal::count())->toBe(0)
        ->and($sinPago->usuario->notificaciones()->where('titulo', 'Reserva vencida')->exists())->toBeTrue();
});

it('runs the release every minute', function () {
    $evento = collect(app(Schedule::class)->events())
        ->first(fn ($evento) => str_contains((string) $evento->command, 'reservas:liberar-vencidas'));

    expect($evento?->expression)->toBe('* * * * *');
});

it('stops the deadline once part of the price was paid', function () {
    $reserva = Reserva::factory()->create(['monto_total' => 20]);

    Pago::factory()->for($reserva, 'reserva')->create(['monto' => 5, 'estado_pago' => 'Pendiente'])->aprobar();

    expect($reserva->fresh())->estado_reserva->toBe('Pendiente')
        ->fecha_expiracion->toBeNull();
});
