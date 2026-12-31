<?php

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Venta;
use App\Models\Viaje;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

/**
 * Datos de una compra de invitado con la clave que envía el formulario.
 *
 * @return array<string, mixed>
 */
function envioDeCompra(string $clave = 'clave-del-formulario'): array
{
    return [
        'pasajeros' => [datosPasajero()],
        'contacto' => ['nombre' => 'Ana Paz', 'correo' => 'ana@example.com'],
        'acepta_politica' => true,
        'clave_idempotencia' => $clave,
    ];
}

function retenerUnAsiento(Viaje $viaje): void
{
    test()->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 1)])->assertCreated();
}

it('answers a repeated purchase with the order already created', function () {
    $viaje = viajeEnVenta();
    retenerUnAsiento($viaje);
    $envio = envioDeCompra();

    $primera = $this->postJson(route('compra.store', $viaje), $envio)->assertCreated();
    $this->postJson(route('compra.store', $viaje), $envio)
        ->assertOk()
        ->assertJsonPath('codigo_reserva', $primera->json('codigo_reserva'));

    expect(Reserva::count())->toBe(1)
        ->and($viaje->fresh()->asientos_disponibles)->toBe(9);
});

it('does not hand an order to another browser or to other passengers', function (string $cambio) {
    $viaje = viajeEnVenta();
    retenerUnAsiento($viaje);
    $envio = envioDeCompra();
    $this->postJson(route('compra.store', $viaje), $envio)->assertCreated();

    if ($cambio === 'otro navegador') {
        $this->flushSession();
    } else {
        $envio['pasajeros'] = [datosPasajero()];
    }

    retenerUnAsiento($viaje);
    $this->postJson(route('compra.store', $viaje), $envio)->assertCreated();

    expect(Reserva::count())->toBe(2);
})->with(['otro navegador', 'otros pasajeros']);

it('lets the same key be used again after a failed attempt', function () {
    $viaje = viajeEnVenta();
    $envio = envioDeCompra();

    $this->postJson(route('compra.store', $viaje), $envio)->assertUnprocessable()->assertJsonValidationErrors('asientos');

    retenerUnAsiento($viaje);
    $this->postJson(route('compra.store', $viaje), $envio)->assertCreated();
});

it('does not sell or collect twice when the counter form is sent twice', function () {
    $viaje = viajeEnVenta();
    $this->actingAs(Usuario::factory()->conPermisos(['ventas.registrar'])->create());
    $envio = [
        'id_viaje' => $viaje->id_viaje,
        'pasajeros' => [datosPasajero()],
        'metodo_pago' => 'Efectivo',
        'caja' => 'Caja 1',
        'clave_idempotencia' => 'venta-en-caja',
    ];

    $primera = $this->postJson(route('ventas.store'), $envio)->assertCreated();
    $this->postJson(route('ventas.store'), $envio)
        ->assertOk()
        ->assertJsonPath('codigo_reserva', $primera->json('codigo_reserva'));

    expect(Reserva::count())->toBe(1)
        ->and(Venta::count())->toBe(1)
        ->and(Pago::count())->toBe(1);
});
