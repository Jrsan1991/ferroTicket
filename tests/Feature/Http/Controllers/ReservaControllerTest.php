<?php

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the reservations', function () {
    $this->getJson(route('reservas.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists only the reservations of a user without reservas.ver', function () {
        $usuario = Usuario::factory()->create();
        $propia = Reserva::factory()->for($usuario, 'usuario')->create();
        Reserva::factory()->create();

        $this->actingAs($usuario)
            ->getJson(route('reservas.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_reserva', $propia->id_reserva);
    });

    it('lists every reservation with the reservas.ver permission', function () {
        Reserva::factory()->count(2)->create();

        $this->actingAs(Usuario::factory()->conPermisos(['reservas.ver'])->create())
            ->getJson(route('reservas.index'))
            ->assertOk()
            ->assertJsonCount(2);
    });
});

describe('show', function () {
    it('shows the reservation to its owner', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs($reserva->usuario)
            ->getJson(route('reservas.show', $reserva))
            ->assertOk()
            ->assertJsonPath('id_reserva', $reserva->id_reserva);
    });

    it('returns 403 for another user reservation', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('reservas.show', Reserva::factory()->create()))
            ->assertForbidden();
    });
});

describe('store', function () {
    it('reserves seats priced with the valid fare of each passenger type', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
        $adulto = Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['precio' => 20]);
        $nino = Tarifa::factory()->for($viaje->ruta, 'ruta')->paraTipo('Nino')->create(['precio' => 10]);
        $usuario = Usuario::factory()->create();

        $this->actingAs($usuario)
            ->postJson(route('reservas.store'), [
                'id_viaje' => $viaje->id_viaje,
                'pasajeros' => [
                    ['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => '1100000007', 'tipo_pasajero' => 'Adulto'],
                    ['nombre' => 'Luis', 'apellido' => 'Paz', 'identificacion' => '1100000015', 'tipo_pasajero' => 'Nino', 'fecha_nacimiento' => now()->subYears(8)->toDateString()],
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('monto_total', '30.00')
            ->assertJsonPath('estado_reserva', 'Pendiente')
            ->assertJsonCount(2, 'pasajeros');

        $reserva = $usuario->reservas()->sole();

        expect($reserva->cantidad_pasajeros)->toBe(2)
            ->and($reserva->boletos()->pluck('estado_boleto')->unique()->all())->toBe(['Pendiente'])
            ->and($reserva->boletos()->pluck('id_tarifa')->all())->toEqualCanonicalizing([$adulto->id_tarifa, $nino->id_tarifa])
            ->and($viaje->fresh()->asientos_disponibles)->toBe(8);

        $this->assertDatabaseHas(BitacoraAuditoria::class, [
            'accion' => 'Crear', 'entidad' => 'Reserva', 'id_entidad' => $reserva->id_reserva, 'id_usuario' => $usuario->id_usuario,
        ]);
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('reservas.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_viaje', 'pasajeros']);
    });

    it('returns 422 when the trip does not accept reservations', function () {
        $viaje = Viaje::factory()->cancelado()->create();

        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('reservas.store'), [
                'id_viaje' => $viaje->id_viaje,
                'pasajeros' => [['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => '1100000007', 'tipo_pasajero' => 'Adulto']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_viaje' => 'El viaje no admite reservas.']);
    });

    it('returns 422 when there are not enough seats', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 1]);
        Tarifa::factory()->for($viaje->ruta, 'ruta')->create();

        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('reservas.store'), [
                'id_viaje' => $viaje->id_viaje,
                'pasajeros' => [
                    ['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => '1100000007', 'tipo_pasajero' => 'Adulto'],
                    ['nombre' => 'Luis', 'apellido' => 'Paz', 'identificacion' => '1100000015', 'tipo_pasajero' => 'Adulto'],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pasajeros' => 'Solo queda 1 asiento disponible.']);

        expect($viaje->fresh()->asientos_disponibles)->toBe(1);
    });

    it('returns 422 when no fare is valid for a passenger type', function () {
        $viaje = Viaje::factory()->create();
        Tarifa::factory()->for($viaje->ruta, 'ruta')->vencida()->create();

        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('reservas.store'), [
                'id_viaje' => $viaje->id_viaje,
                'pasajeros' => [['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => '1100000007', 'tipo_pasajero' => 'Adulto']],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pasajeros.0.tipo_pasajero' => 'No existe una tarifa vigente para el tipo de pasajero Adulto.']);

        expect(Reserva::count())->toBe(0);
    });
});

describe('update', function () {
    it('cancels the reservation, voids its tickets and releases their seats', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
        $reserva = Reserva::factory()->for($viaje)->confirmada()->create(['cantidad_pasajeros' => 2]);
        Boleto::factory()->count(2)->for($reserva)->create();

        $this->actingAs($reserva->usuario)
            ->patchJson(route('reservas.update', $reserva), ['estado_reserva' => 'Cancelada'])
            ->assertOk()
            ->assertJsonPath('estado_reserva', 'Cancelada');

        expect($reserva->boletos()->pluck('estado_boleto')->unique()->all())->toBe(['Anulado'])
            ->and($viaje->fresh()->asientos_disponibles)->toBe(10);
    });

    it('returns 409 when the reservation is already cancelled', function () {
        $reserva = Reserva::factory()->cancelada()->create();

        $this->actingAs($reserva->usuario)
            ->patchJson(route('reservas.update', $reserva), ['estado_reserva' => 'Cancelada'])
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La reserva ya está cancelada');
    });

    it('returns 409 when the trip has already departed', function () {
        $viaje = Viaje::factory()->create(['fecha_hora_salida' => now()->subHour(), 'fecha_hora_llegada' => now()->addHour()]);
        $reserva = Reserva::factory()->for($viaje)->confirmada()->create();

        $this->actingAs($reserva->usuario)
            ->patchJson(route('reservas.update', $reserva), ['estado_reserva' => 'Cancelada'])
            ->assertConflict()
            ->assertJsonPath('mensaje', 'No se puede cancelar la reserva de un viaje que ya partió');
    });

    it('returns 403 for another user reservation', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('reservas.update', $reserva), ['estado_reserva' => 'Cancelada'])
            ->assertForbidden();

        expect($reserva->fresh()->estado_reserva)->toBe('Pendiente');
    });
});

describe('inertia views', function () {
    it('renders the reservas/Index page with only the own reservations', function () {
        $usuario = Usuario::factory()->create();
        $propia = Reserva::factory()->for($usuario, 'usuario')->create();
        Reserva::factory()->create();

        $this->actingAs($usuario)
            ->get(route('reservas.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('reservas/Index')
                ->has('reservas', 1)
                ->where('reservas.0.id_reserva', $propia->id_reserva)
                ->where('puedeVerTodas', false));
    });

    it('renders reservas/Create with only bookable trips', function () {
        $disponible = Viaje::factory()->create(['asientos_disponibles' => 5]);
        Viaje::factory()->create(['asientos_disponibles' => 0]);

        $this->actingAs(Usuario::factory()->create())
            ->get(route('reservas.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('reservas/Create')
                ->has('viajes', 1)
                ->where('viajes.0.id_viaje', $disponible->id_viaje)
                ->where('viajes.0.cupos_libres', 5));
    });

    it('renders reservas/Show and allows the owner to cancel', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs($reserva->usuario)
            ->get(route('reservas.show', $reserva))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('reservas/Show')
                ->where('reserva.id_reserva', $reserva->id_reserva)
                ->where('puedeCancelar', true));
    });

    it('offers to correct the passengers only while the booking has no payments', function () {
        $usuario = Usuario::factory()->create();
        $this->actingAs($usuario)
            ->postJson(route('reservas.store'), ['id_viaje' => viajeEnVenta()->id_viaje, 'pasajeros' => [
                datosPasajero(['identificacion' => '1100000015']),
                datosPasajero(['identificacion' => '0102030400']),
            ]])
            ->assertCreated();
        $reserva = Reserva::sole();

        // Los pasajeros salen en el orden en que se registraron, no por su documento.
        $this->get(route('reservas.show', $reserva))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('puedeCorregir', true)
                ->where('tarifas.0.precio', '10.00')
                ->where('reserva.pasajeros.0.identificacion', '1100000015')
                ->where('reserva.pasajeros.1.identificacion', '0102030400'));

        Pago::factory()->for($reserva, 'reserva')->create(['estado_pago' => 'Pendiente', 'monto' => 5]);

        $this->get(route('reservas.show', $reserva))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('puedeCorregir', false)
                ->where('tarifas', []));
    });

    it('redirects to reservas.show after booking via browser form', function () {
        $viaje = Viaje::factory()->create(['asientos_disponibles' => 5, 'capacidad_total' => 5]);
        Tarifa::factory()->create(['id_ruta' => $viaje->id_ruta, 'tipo_pasajero' => 'Adulto']);

        $this->actingAs(Usuario::factory()->create())
            ->post(route('reservas.store'), [
                'id_viaje' => $viaje->id_viaje,
                'pasajeros' => [[
                    'nombre' => 'Ana',
                    'apellido' => 'Pérez',
                    'identificacion' => '0102030400',
                    'tipo_pasajero' => 'Adulto',
                ]],
            ])
            ->assertRedirect(route('reservas.show', Reserva::sole()));
    });

    it('redirects back after cancelling via browser form', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs($reserva->usuario)
            ->from(route('reservas.show', $reserva))
            ->patch(route('reservas.update', $reserva), ['estado_reserva' => 'Cancelada'])
            ->assertRedirect(route('reservas.show', $reserva));

        expect($reserva->fresh()->estado_reserva)->toBe('Cancelada');
    });
});
