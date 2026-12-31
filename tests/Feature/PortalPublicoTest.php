<?php

use App\Models\AtractivoTuristico;
use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Tarifa;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00', 'America/Guayaquil')));

it('lists trips on sale with live free seats and fares without signing in', function () {
    $viaje = viajeEnVenta(10);
    Boleto::factory()->for(Reserva::factory()->for($viaje, 'viaje'), 'reserva')->create();
    ReservaTemporal::factory()->create(['id_viaje' => $viaje->id_viaje]);
    ReservaTemporal::factory()->vencida()->create([
        'id_viaje' => $viaje->id_viaje,
        'id_asiento' => asientosLibres($viaje, 10)[5],
    ]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Welcome')
            ->has('viajes', 1)
            // Diez asientos menos uno reservado y uno retenido; la retención vencida no cuenta.
            ->where('viajes.0.cupos_libres', 8)
            ->where('viajes.0.tarifas.0.tipo_pasajero', 'Adulto')
            ->where('viajes.0.tarifas.0.precio', '10.00'));
});

it('filters by route, local date and time of day', function () {
    $horario = fn (string $local) => ['fecha_hora_salida' => CarbonImmutable::parse($local, 'America/Guayaquil')->utc(), 'fecha_hora_llegada' => null];
    $manana = viajeEnVenta(10, $horario('2027-01-10 08:00'));
    // Las 19:00 de Ecuador ya son el día siguiente en UTC.
    $noche = Viaje::factory()->for($manana->ruta, 'ruta')->create($horario('2027-01-10 19:00'));
    Viaje::factory()->for($manana->ruta, 'ruta')->create($horario('2027-01-11 19:00'));
    viajeEnVenta(10, $horario('2027-01-10 19:30'));

    $this->getJson(route('home', ['ruta' => $manana->id_ruta, 'fecha' => '2027-01-10', 'horario' => 'noche']))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id_viaje', $noche->id_viaje);

    $this->getJson(route('home', ['ruta' => $manana->id_ruta, 'fecha' => '2027-01-10', 'horario' => 'manana']))
        ->assertJsonCount(1)
        ->assertJsonPath('0.id_viaje', $manana->id_viaje);
});

it('does not offer past, suspended or inactive-route trips', function () {
    viajeEnVenta(10, ['fecha_hora_salida' => now()->subHour()]);
    viajeEnVenta(10, ['estado_viaje' => 'Suspendido']);
    viajeEnVenta(10)->ruta->update(['estado_ruta' => 'Inactiva']);

    $this->getJson(route('home'))->assertOk()->assertExactJson([]);
});

it('returns expired unpaid reservations to sale before counting seats', function () {
    $viaje = viajeEnVenta(4);
    $reserva = Reserva::factory()->expirada()->for($viaje, 'viaje')->create();
    Boleto::factory()->for($reserva, 'reserva')->create();

    $this->getJson(route('home'))->assertJsonPath('0.cupos_libres', 4);

    expect($reserva->fresh()->estado_reserva)->toBe('Cancelada');
});

it('shows a sample of the authorized tourism catalog', function () {
    AtractivoTuristico::factory()->create(['estado' => 'Autorizado', 'nombre_emprendimiento' => 'Museo de la sal']);
    AtractivoTuristico::factory()->create(['estado' => 'Pendiente']);

    $this->get(route('home'))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('atractivos', 1)
        ->where('atractivos.0.nombre_emprendimiento', 'Museo de la sal'));
});

it('rejects an unknown time of day', function () {
    $this->getJson(route('home', ['horario' => 'madrugada']))->assertUnprocessable()->assertJsonValidationErrors('horario');
});

it('shows a trip without free seats as sold out instead of hiding it', function () {
    $viaje = viajeEnVenta(1);
    Tarifa::factory()->for($viaje->ruta, 'ruta')->paraTipo('Nino')->create(['precio' => 4]);
    ReservaTemporal::factory()->create(['id_viaje' => $viaje->id_viaje]);

    $this->getJson(route('home'))->assertJsonCount(1)->assertJsonPath('0.cupos_libres', 0);
});
