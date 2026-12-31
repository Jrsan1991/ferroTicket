<?php

use App\Actions\Facturacion\ClaveAcceso;
use App\Actions\Facturacion\RidePdf;
use App\Actions\Facturacion\ServicioSri;
use App\Exceptions\SriNoDisponible;
use App\Models\FacturaElectronica;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
});

/**
 * Venta de un pasajero en la taquilla, que se factura al cobrarse.
 *
 * @param  array<string, mixed>  $datos
 */
function venderEnTaquilla(Viaje $viaje, array $datos = []): TestResponse
{
    return test()->actingAs(Usuario::factory()->conPermisos(['ventas.registrar'])->create())
        ->postJson(route('ventas.store'), [
            'id_viaje' => $viaje->id_viaje,
            'pasajeros' => [datosPasajero()],
            'metodo_pago' => 'Efectivo',
            'caja' => 'Caja 1',
            ...$datos,
        ]);
}

/**
 * Sustituye el SRI por uno que responde lo que la prueba necesita.
 *
 * @param  Closure(): array{autorizada: bool, numero: string|null, mensaje: string|null, simulada: bool}  $respuesta
 */
function sriQueResponde(Closure $respuesta): void
{
    app()->instance(ServicioSri::class, new class($respuesta) implements ServicioSri
    {
        public function __construct(private Closure $respuesta) {}

        public function autorizar(FacturaElectronica $factura): array
        {
            return ($this->respuesta)();
        }
    });
}

it('computes the check digit of the access key with modulo 11', function () {
    // Ejemplo de la ficha técnica de comprobantes electrónicos del SRI.
    expect(ClaveAcceso::digitoVerificador('41261533'))->toBe(6);
});

it('invoices a paid sale and gets it authorized after answering', function () {
    $this->withoutDefer();
    config(['ferrocarril.porcentaje_iva' => 15]);

    venderEnTaquilla(viajeEnVenta())->assertCreated();

    $factura = FacturaElectronica::sole();
    $xml = simplexml_load_string($factura->xml);

    expect($factura)
        ->estado->toBe('Autorizada')
        ->simulada->toBeTrue()
        ->monto_impuesto->toBe('1.50')
        ->importe_total->toBe('11.50')
        ->tipo_identificacion->toBe('ConsumidorFinal')
        ->and($factura->numero())->toBe('001-001-000000001')
        ->and($factura->clave_acceso)->toHaveLength(49)->toContain(config('facturacion.emisor.ruc'))
        ->and((string) $xml->infoTributaria->claveAcceso)->toBe($factura->clave_acceso)
        ->and((string) $xml->infoFactura->importeTotal)->toBe('11.50');
});

it('prints the category of each fare on the RIDE even with a long route name', function () {
    $this->withoutDefer();
    $viaje = viajeEnVenta();
    $viaje->ruta->update(['nombre' => 'Tren de la Libertad Ibarra - Salinas, recorrido turístico']);

    venderEnTaquilla($viaje)->assertCreated();

    expect(app(RidePdf::class)(FacturaElectronica::sole()))->toContain('Adulto');
});

it('numbers the invoices one after another', function () {
    $viaje = viajeEnVenta();

    venderEnTaquilla($viaje)->assertCreated();
    venderEnTaquilla($viaje)->assertCreated();

    expect(FacturaElectronica::orderBy('id_factura')->pluck('secuencial')->all())->toBe([1, 2]);
});

it('keeps the invoice queued and retries it while the SRI is unavailable', function () {
    $this->withoutDefer();
    sriQueResponde(fn () => throw new SriNoDisponible('El SRI no responde.'));

    venderEnTaquilla(viajeEnVenta())->assertCreated();

    expect(FacturaElectronica::sole())->estado->toBe('Pendiente')->intentos->toBe(1)->mensaje->toBe('El SRI no responde.');

    app()->forgetInstance(ServicioSri::class);
    $this->artisan('facturas:reintentar')->assertSuccessful();

    expect(FacturaElectronica::sole()->estado)->toBe('Pendiente');

    $this->travel(3)->minutes();
    $this->artisan('facturas:reintentar')->assertSuccessful();

    expect(FacturaElectronica::sole())->estado->toBe('Autorizada')->intentos->toBe(2);
});

it('stops retrying by itself after the configured attempts', function () {
    $this->withoutDefer();
    config(['facturacion.max_intentos' => 2]);
    sriQueResponde(fn () => throw new SriNoDisponible('El SRI no responde.'));

    venderEnTaquilla(viajeEnVenta())->assertCreated();
    $this->travel(1)->hours();
    $this->artisan('facturas:reintentar');
    $this->travel(1)->days();
    $this->artisan('facturas:reintentar');

    expect(FacturaElectronica::sole())->intentos->toBe(2)->proximo_intento_en->toBeNull();
});

it('records why the SRI rejects an invoice', function () {
    $this->withoutDefer();
    sriQueResponde(fn () => ['autorizada' => false, 'numero' => null, 'mensaje' => 'RUC emisor no autorizado.', 'simulada' => true]);

    venderEnTaquilla(viajeEnVenta())->assertCreated();

    expect(FacturaElectronica::sole())->estado->toBe('Rechazada')->mensaje->toBe('RUC emisor no autorizado.');
});

it('identifies the buyer of a sale above the final consumer limit', function () {
    $viaje = viajeEnVenta();
    Tarifa::query()->update(['precio' => 60]);
    $pasajero = datosPasajero();

    venderEnTaquilla($viaje, ['pasajeros' => [$pasajero], 'fiscal' => ['tipo_identificacion' => 'ConsumidorFinal']])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('fiscal.tipo_identificacion');

    venderEnTaquilla($viaje, ['pasajeros' => [$pasajero]])->assertCreated();

    expect(FacturaElectronica::sole())->tipo_identificacion->toBe('Cedula')->identificacion->toBe($pasajero['identificacion']);
});

it('invoices with the data given at the counter', function () {
    venderEnTaquilla(viajeEnVenta(), ['fiscal' => [
        'tipo_identificacion' => 'Pasaporte',
        'identificacion' => 'XA123456',
        'razon_social' => 'Jane Traveller',
    ]])->assertCreated();

    expect(FacturaElectronica::sole())->tipo_identificacion->toBe('Pasaporte')->razon_social->toBe('Jane Traveller');
});

it('gives the documents of an invoice only to the buyer and the finance team', function () {
    $this->withoutDefer();
    $comprador = Usuario::factory()->create();
    $this->actingAs($comprador)
        ->postJson(route('reservas.store'), ['id_viaje' => viajeEnVenta()->id_viaje, 'pasajeros' => [datosPasajero()]])
        ->assertCreated();
    $reserva = Reserva::sole();
    $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
        ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 10, 'metodo_pago' => 'Efectivo'])
        ->assertCreated();
    $clave = FacturaElectronica::sole()->clave_acceso;

    $this->actingAs($comprador)->get(route('reservas.factura', [$reserva, 'xml']))
        ->assertOk()
        ->assertHeader('content-disposition', "attachment; filename=\"{$clave}.xml\"");
    $this->actingAs($comprador)->get(route('reservas.factura', [$reserva, 'ride']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    $this->actingAs(Usuario::factory()->conPermisos(['pagos.ver'])->create())
        ->get(route('reservas.factura', [$reserva, 'xml']))
        ->assertOk();
    $this->actingAs(Usuario::factory()->create())
        ->get(route('reservas.factura', [$reserva, 'xml']))
        ->assertForbidden();

    FacturaElectronica::query()->update(['estado' => 'Pendiente']);

    $this->actingAs($comprador)->get(route('reservas.factura', [$reserva, 'xml']))->assertNotFound();
});

it('gives a guest the documents only through the signed link', function () {
    $this->withoutDefer();
    $reserva = ordenPagada();

    $this->get($reserva->urlInvitado('ordenes.factura', ['formato' => 'ride']))->assertOk();
    $this->get(route('ordenes.factura', [$reserva, 'ride']))->assertForbidden();
});

it('lets only staff who edit payments resend an invoice', function () {
    $factura = FacturaElectronica::factory()->create();

    $this->actingAs(Usuario::factory()->conPermisos(['pagos.ver'])->create())
        ->postJson(route('facturas.reintentar', $factura))
        ->assertForbidden();
    $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar'])->create())
        ->postJson(route('facturas.reintentar', $factura))
        ->assertOk()
        ->assertJsonPath('intentos', 1);
});
