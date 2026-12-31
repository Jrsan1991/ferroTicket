<?php

use App\Models\Pago;
use App\Models\ReglaDescuento;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->operador = Usuario::factory()->conPermisos(['ventas.registrar'])->create();
});

/**
 * Datos de una venta de un pasajero en el viaje.
 *
 * @param  array<string, mixed>  $atributos
 * @return array<string, mixed>
 */
function datosVenta(Viaje $viaje, array $atributos = []): array
{
    return [
        'id_viaje' => $viaje->id_viaje,
        'pasajeros' => [datosPasajero()],
        'metodo_pago' => 'Efectivo',
        'caja' => 'Caja 2',
        ...$atributos,
    ];
}

it('sells in person: takes the seats, collects and issues the tickets at once', function () {
    $viaje = viajeEnVenta(10);
    $asiento = asientosLibres($viaje, 10)[6];

    $this->actingAs($this->operador)
        ->postJson(route('ventas.store'), datosVenta($viaje, ['asientos' => [$asiento]]))
        ->assertCreated()
        ->assertJsonPath('canal', 'Taquilla')
        ->assertJsonPath('estado_reserva', 'Confirmada')
        ->assertJsonPath('boletos.0.estado_boleto', 'Emitido');

    $reserva = Reserva::sole();

    expect($viaje->asientos()->where('estado', 'Vendido')->sole()->id_asiento)->toBe($asiento)
        ->and($viaje->fresh()->asientos_disponibles)->toBe(9)
        ->and($reserva->id_usuario)->toBeNull()
        ->and(Venta::sole())
        ->canal->toBe('Taquilla')
        ->id_operador->toBe($this->operador->id_usuario)
        ->caja->toBe('Caja 2')
        ->metodo_pago->toBe('Efectivo')
        ->monto->toBe('10.00')
        ->estado->toBe('Registrada')
        ->and(Pago::sole())->estado_pago->toBe('Aprobado')->id_usuario->toBe($this->operador->id_usuario);
});

it('does not sell a seat that a web buyer is holding', function () {
    $viaje = viajeEnVenta(10);
    [$retenido] = asientosLibres($viaje, 1);
    ReservaTemporal::factory()->create(['id_viaje' => $viaje->id_viaje, 'id_asiento' => $retenido]);

    $this->actingAs($this->operador)
        ->postJson(route('ventas.store'), datosVenta($viaje, ['asientos' => [$retenido]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('asientos');

    expect(Reserva::count())->toBe(0)->and(Venta::count())->toBe(0)->and(Pago::count())->toBe(0);
});

it('sells nothing when there are not enough seats', function () {
    $viaje = viajeEnVenta(1);

    $this->actingAs($this->operador)
        ->postJson(route('ventas.store'), datosVenta($viaje, ['pasajeros' => [datosPasajero(), datosPasajero()]]))
        ->assertJsonValidationErrors(['pasajeros' => 'Solo queda 1 asiento disponible.']);

    expect(Reserva::count())->toBe(0);
});

it('does not ask for documents that the operator checks in person', function () {
    $viaje = viajeEnVenta(10);
    ReglaDescuento::factory()->create(['tipo_pasajero' => 'Discapacidad']);

    $this->actingAs($this->operador)
        ->postJson(route('ventas.store'), datosVenta($viaje, ['pasajeros' => [datosPasajero(['tipo_pasajero' => 'Discapacidad'])]]))
        ->assertCreated()
        ->assertJsonPath('monto_total', '5.00');
});

it('requires the reference of a bank transfer', function () {
    $this->actingAs($this->operador)
        ->postJson(route('ventas.store'), datosVenta(viajeEnVenta(10), ['metodo_pago' => 'Transferencia']))
        ->assertJsonValidationErrors('referencia_transaccion');
});

it('is closed to accounts without the sales permission', function () {
    $this->actingAs(Usuario::factory()->create());

    $this->get(route('taquilla'))->assertForbidden();
    $this->getJson(route('ventas.index'))->assertForbidden();
    $this->postJson(route('ventas.store'), datosVenta(viajeEnVenta(10)))->assertForbidden();
});

it('shows the point of sale with the seat map of the chosen trip', function () {
    $viaje = viajeEnVenta(10);

    $this->actingAs($this->operador)
        ->get(route('taquilla', ['viaje' => $viaje->id_viaje]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('taquilla/Index')
            ->where('viajeSeleccionado', $viaje->id_viaje)
            ->has('vagones.0.asientos', 10)
            ->where('tarifas.0.precio', '10.00')
            ->has('viajes', 1));
});

it('records web sales too and voids them when the booking is cancelled', function () {
    $viaje = viajeEnVenta(10);
    $this->actingAs(Usuario::factory()->create())
        ->postJson(route('reservas.store'), ['id_viaje' => $viaje->id_viaje, 'pasajeros' => [datosPasajero()]])
        ->assertCreated();
    $reserva = Reserva::sole();

    expect(Venta::count())->toBe(0);

    Pago::factory()->for($reserva, 'reserva')->create(['monto' => 10, 'estado_pago' => 'Pendiente', 'id_usuario' => $this->operador->id_usuario])->aprobar();

    expect(Venta::sole())->canal->toBe('Web')->id_operador->toBe($this->operador->id_usuario)->estado->toBe('Registrada');

    $reserva->fresh()->cancelar();

    expect(Venta::sole()->estado)->toBe('Anulada');
});

it('lists the sales of the day with channel, register and operator', function () {
    Venta::factory()->create(['canal' => 'Taquilla', 'caja' => 'Caja 2', 'id_operador' => $this->operador->id_usuario]);
    Venta::factory()->create(['canal' => 'Web']);
    Venta::factory()->create(['fecha_venta' => now()->subDays(3)]);

    $this->actingAs($this->operador)
        ->get(route('ventas.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->component('ventas/Index')->has('ventas', 2));

    $this->getJson(route('ventas.index', ['canal' => 'Taquilla']))
        ->assertJsonCount(1)
        ->assertJsonPath('0.caja', 'Caja 2')
        ->assertJsonPath('0.operador.id_usuario', $this->operador->id_usuario);
});
