<?php

use App\Models\Pasajero;
use App\Models\ReglaDescuento;
use App\Models\Reserva;
use App\Models\ReservaTemporal;
use App\Models\Usuario;
use App\Models\Viaje;
use App\Notifications\AvisoOrden;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');
});

/**
 * Retiene un asiento por pasajero y envía la compra.
 *
 * @param  array<int, array<string, mixed>>  $pasajeros
 * @param  array<string, mixed>  $datos
 */
function comprar(Viaje $viaje, array $pasajeros, array $datos = []): TestResponse
{
    test()->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, count($pasajeros))])->assertCreated();

    return test()->post(route('compra.store', $viaje), [
        'pasajeros' => $pasajeros,
        'contacto' => ['nombre' => 'Ana Paz', 'correo' => 'ana@example.com', 'telefono' => '0990000000'],
        'acepta_politica' => true,
        ...$datos,
    ], ['Accept' => 'application/json']);
}

it('lets a guest buy the held seats with a full breakdown', function () {
    $viaje = viajeEnVenta(10);
    ReglaDescuento::factory()->create(['porcentaje' => 50]);
    $asientos = asientosLibres($viaje, 2);

    comprar($viaje, [
        datosPasajero(),
        datosPasajero(['nombre' => 'Luis', 'tipo_pasajero' => 'Nino', 'fecha_nacimiento' => now()->subYears(8)->toDateString()]),
    ])->assertCreated();

    $reserva = Reserva::sole();

    expect($reserva)
        ->id_usuario->toBeNull()
        ->canal->toBe('Web')
        ->tipo_orden->toBe('Grupal')
        ->estado_reserva->toBe('Pendiente')
        ->subtotal->toBe('20.00')
        ->total_descuento->toBe('5.00')
        ->monto_total->toBe('15.00')
        ->correo_contacto->toBe('ana@example.com')
        ->version_politica->toBe(config('lopdp.version'))
        ->ip_consentimiento->not->toBeNull()
        ->and($viaje->asientos()->where('estado', 'Reservado')->pluck('id_asiento')->all())->toEqualCanonicalizing($asientos)
        ->and($reserva->boletos()->orderBy('id_boleto')->pluck('precio')->all())->toBe(['10.00', '5.00'])
        ->and(ReservaTemporal::count())->toBe(0);

    Notification::assertSentOnDemand(AvisoOrden::class, fn (AvisoOrden $aviso) => str_contains($aviso->enlace, 'signature='));
});

it('sends a guest to the signed link of the order', function () {
    $viaje = viajeEnVenta(10);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 1)]);

    $respuesta = $this->post(route('compra.store', $viaje), [
        'pasajeros' => [datosPasajero()],
        'contacto' => ['nombre' => 'Ana Paz', 'correo' => 'ana@example.com'],
        'acepta_politica' => true,
    ]);

    $respuesta->assertRedirect();
    expect($respuesta->headers->get('Location'))->toContain('/ordenes/'.Reserva::sole()->codigo_reserva)->toContain('signature=');
    $this->get($respuesta->headers->get('Location'))->assertOk();
});

it('adds the configured tax to the discounted subtotal', function () {
    config(['ferrocarril.porcentaje_iva' => 15]);

    comprar(viajeEnVenta(10), [datosPasajero()])
        ->assertCreated()
        ->assertJsonPath('porcentaje_impuesto', '15.00')
        ->assertJsonPath('monto_impuesto', '1.50')
        ->assertJsonPath('monto_total', '11.50');
});

it('previews the breakdown without creating anything', function () {
    $viaje = viajeEnVenta(10);
    ReglaDescuento::factory()->create(['porcentaje' => 50, 'tipo_pasajero' => 'Discapacidad']);

    $this->postJson(route('compra.cotizar', $viaje), [
        'pasajeros' => [datosPasajero(), datosPasajero(['tipo_pasajero' => 'Discapacidad'])],
    ])
        ->assertOk()
        ->assertJsonPath('subtotal', '20.00')
        ->assertJsonPath('total_descuento', '5.00')
        ->assertJsonPath('monto_total', '15.00')
        ->assertJsonPath('lineas.1.precio', '5.00');

    expect(Reserva::count())->toBe(0);
});

it('requires the data policy from a guest', function () {
    comprar(viajeEnVenta(10), [datosPasajero()], ['acepta_politica' => false])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('acepta_politica');

    expect(Reserva::count())->toBe(0);
});

it('keeps the order of a signed-in buyer in their account and records the missing consent', function () {
    $usuario = Usuario::factory()->sinConsentimiento()->create();
    $this->actingAs($usuario);

    comprar(viajeEnVenta(10), [datosPasajero()], ['acepta_politica' => false])->assertJsonValidationErrors('acepta_politica');
    $this->flushSession();
    $this->actingAs($usuario);
    comprar(viajeEnVenta(10), [datosPasajero()])->assertCreated();

    expect(Reserva::sole())->id_usuario->toBe($usuario->id_usuario)->version_politica->toBeNull()
        ->and($usuario->fresh()->haAceptadoPolitica())->toBeTrue();
    Notification::assertNothingSent();
});

it('lets an authorized agency buy a larger group in one order', function () {
    $pasajeros = array_map(fn () => datosPasajero(), range(1, 11));

    $this->actingAs(Usuario::factory()->conPermisos(['reservas.grupales'])->create());
    comprar(viajeEnVenta(20), $pasajeros)->assertCreated();

    expect(Reserva::sole())->canal->toBe('Agencia')->tipo_orden->toBe('Grupal')->cantidad_pasajeros->toBe(11);
});

it('rejects the purchase once the hold expired', function () {
    $viaje = viajeEnVenta(10);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 1)])->assertCreated();
    $this->travel(11)->minutes();

    $this->postJson(route('compra.store', $viaje), [
        'pasajeros' => [datosPasajero()],
        'contacto' => ['nombre' => 'Ana', 'correo' => 'ana@example.com'],
        'acepta_politica' => true,
    ])->assertJsonValidationErrors(['asientos' => 'Tu retención de asientos venció. Vuelve a elegirlos.']);

    expect(Reserva::count())->toBe(0);
});

it('requires one passenger for each held seat', function () {
    $viaje = viajeEnVenta(10);
    $this->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, 2)])->assertCreated();

    $this->postJson(route('compra.store', $viaje), [
        'pasajeros' => [datosPasajero()],
        'contacto' => ['nombre' => 'Ana', 'correo' => 'ana@example.com'],
        'acepta_politica' => true,
    ])->assertJsonValidationErrors(['asientos' => 'El número de pasajeros no coincide con el de asientos retenidos.']);
});

it('checks the identification according to the document type', function () {
    $viaje = viajeEnVenta(10);
    $validar = fn (array $pasajero) => $this->postJson(route('compra.cotizar', $viaje), ['pasajeros' => [datosPasajero($pasajero)]]);

    $validar(['identificacion' => '1710034064'])
        ->assertJsonValidationErrors(['pasajeros.0.identificacion' => 'El número de cédula no es válido.']);
    $validar(['tipo_documento' => 'Pasaporte', 'identificacion' => 'AB123456'])->assertOk();
    $validar(['tipo_documento' => 'Pasaporte', 'identificacion' => 'AB 12'])->assertJsonValidationErrors('pasajeros.0.identificacion');
});

it('rejects a discount the passenger is not entitled to', function (array $pasajero, string $campo) {
    $viaje = viajeEnVenta(10);
    ReglaDescuento::factory()->create(['tipo_pasajero' => $pasajero['tipo_pasajero']]);
    $pasajero['fecha_nacimiento'] = isset($pasajero['edad']) ? now()->subYears($pasajero['edad'])->toDateString() : null;

    comprar($viaje, [datosPasajero($pasajero)])->assertUnprocessable()->assertJsonValidationErrors("pasajeros.0.{$campo}");

    expect(Reserva::count())->toBe(0);
})->with([
    'child without birth date' => [['tipo_pasajero' => 'Nino'], 'fecha_nacimiento'],
    'child too old' => [['tipo_pasajero' => 'Nino', 'edad' => 13], 'tipo_pasajero'],
    'senior too young' => [['tipo_pasajero' => 'Tercera edad', 'edad' => 60], 'tipo_pasajero'],
    'disability without document' => [['tipo_pasajero' => 'Discapacidad'], 'respaldo'],
    'student without document' => [['tipo_pasajero' => 'Estudiante'], 'respaldo'],
]);

it('accepts the age limits on the day of the trip', function () {
    $viaje = viajeEnVenta(10, ['fecha_hora_salida' => now()->addDays(10)]);
    ReglaDescuento::factory()->create(['tipo_pasajero' => 'Tercera edad']);
    ReglaDescuento::factory()->create(['tipo_pasajero' => 'Nino']);
    $dia = $viaje->fecha_hora_salida->copy()->setTimezone(config('ferrocarril.zona_horaria'));

    $this->postJson(route('compra.cotizar', $viaje), ['pasajeros' => [
        datosPasajero(['tipo_pasajero' => 'Tercera edad', 'fecha_nacimiento' => $dia->copy()->subYears(65)->toDateString()]),
        datosPasajero(['tipo_pasajero' => 'Nino', 'fecha_nacimiento' => $dia->copy()->subYears(12)->addDay()->toDateString()]),
    ]])->assertJsonMissingValidationErrors(['pasajeros.0.tipo_pasajero', 'pasajeros.1.tipo_pasajero']);
});

it('stores the support document privately and shows it only to the owner or staff', function () {
    $viaje = viajeEnVenta(10);
    ReglaDescuento::factory()->create(['tipo_pasajero' => 'Discapacidad']);
    $usuario = Usuario::factory()->create();
    $this->actingAs($usuario);

    comprar($viaje, [datosPasajero([
        'tipo_pasajero' => 'Discapacidad',
        'respaldo' => UploadedFile::fake()->create('carnet.pdf', 100, 'application/pdf'),
    ])])->assertCreated()->assertJsonMissingPath('pasajeros.0.documento_respaldo')->assertJsonPath('pasajeros.0.tiene_respaldo', true);

    $pasajero = Pasajero::sole();
    Storage::disk('local')->assertExists($pasajero->documento_respaldo);

    $this->get(route('pasajeros.respaldo', $pasajero))->assertOk()->assertDownload();
    $this->actingAs(Usuario::factory()->conPermisos(['reservas.ver'])->create())->get(route('pasajeros.respaldo', $pasajero))->assertOk();
    $this->actingAs(Usuario::factory()->create())->get(route('pasajeros.respaldo', $pasajero))->assertForbidden();

    // Al cancelar la orden el documento deja de tener razón de existir.
    Reserva::sole()->cancelar();
    Storage::disk('local')->assertMissing($pasajero->documento_respaldo);
});

it('rejects a support file that is not an image or PDF', function () {
    comprar(viajeEnVenta(10), [datosPasajero([
        'tipo_pasajero' => 'Estudiante',
        'respaldo' => UploadedFile::fake()->create('notas.exe', 10, 'application/octet-stream'),
    ])])->assertJsonValidationErrors('pasajeros.0.respaldo');
});
