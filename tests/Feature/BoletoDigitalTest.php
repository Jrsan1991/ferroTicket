<?php

use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\Pasajero;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
});

/**
 * Boleto emitido de un viaje que sale a la hora indicada de Ecuador.
 */
function boletoParaLaSalida(string $horaEcuador): Boleto
{
    $salida = CarbonImmutable::parse($horaEcuador, 'America/Guayaquil')->utc();
    $viaje = Viaje::factory()->create(['fecha_hora_salida' => $salida, 'fecha_hora_llegada' => $salida->addHours(2)]);

    return Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create()->refresh();
}

it('signs every issued ticket and detects any change to its code', function () {
    $boleto = Boleto::factory()->create()->refresh();
    $contenido = FirmaBoleto::contenidoQr($boleto);
    [$prefijo, $uuid, $viaje, $firma] = explode('.', $contenido);

    expect($boleto->uuid)->not->toBeNull()->not->toBe(Boleto::factory()->create()->uuid)
        ->and(FirmaBoleto::verificar($contenido)?->id_boleto)->toBe($boleto->id_boleto)
        ->and(FirmaBoleto::verificar("{$prefijo}.{$uuid}.".($viaje + 1).".{$firma}"))->toBeNull()
        ->and(FirmaBoleto::verificar("{$prefijo}.{$uuid}.{$viaje}.".strrev($firma)))->toBeNull()
        ->and(FirmaBoleto::verificar("{$prefijo}.".Str::uuid().".{$viaje}.{$firma}"))->toBeNull();

    // La firma ata también al pasajero.
    Boleto::whereKey($boleto->id_boleto)->update([
        'id_pasajero' => Pasajero::factory()->create(['id_reserva' => $boleto->id_reserva])->id_pasajero,
    ]);

    expect(FirmaBoleto::verificar($contenido))->toBeNull();
});

it('keeps tickets valid after the signing key is rotated', function () {
    $contenido = FirmaBoleto::contenidoQr(Boleto::factory()->create()->refresh());

    config([
        'app.previous_keys' => [config('app.key')],
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
    ]);

    expect(FirmaBoleto::verificar($contenido))->not->toBeNull();
});

it('only allows the state changes of the ticket life cycle', function (string $desde, string $hacia) {
    $boleto = Boleto::factory()->state(['estado_boleto' => $desde])->create();

    expect(fn () => $boleto->update(['estado_boleto' => $hacia]))->toThrow(LogicException::class);
})->with([
    'used back to issued' => ['Usado', 'Emitido'],
    'void back to issued' => ['Anulado', 'Emitido'],
    'used to void' => ['Usado', 'Anulado'],
    'rescheduled to used' => ['Reprogramado', 'Usado'],
]);

it('boards once with the signed QR and rejects a forged one', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 08:00', 'America/Guayaquil'));
    $boleto = boletoParaLaSalida('2027-03-10 10:00');
    $qr = FirmaBoleto::contenidoQr($boleto);
    $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create());
    $validar = fn (string $codigo) => $this->postJson(route('validaciones.store'), ['codigo_boleto' => $codigo, 'estacion' => 'Ibarra']);

    $validar(substr($qr, 0, -3).'xyz')->assertUnprocessable()->assertJsonValidationErrors(['codigo_boleto' => 'alterado']);
    $validar($qr)->assertCreated()->assertJsonPath('resultado', 'Aprobado');
    $validar($qr)->assertCreated()->assertJsonPath('resultado', 'Rechazado');

    expect($boleto->fresh()->estado_boleto)->toBe('Usado');
});

it('boards an evening departure, which already belongs to the next day in UTC', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 18:00', 'America/Guayaquil'));
    $boleto = boletoParaLaSalida('2027-03-10 19:30');

    $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create())
        ->postJson(route('validaciones.store'), ['codigo_boleto' => $boleto->codigo_boleto, 'estacion' => 'Ibarra'])
        ->assertCreated()
        ->assertJsonPath('resultado', 'Aprobado');
});

it('shows the live validity and the QR to the owner of the ticket only', function () {
    $dueno = Usuario::factory()->create();
    $boleto = Boleto::factory()->for(Reserva::factory()->for($dueno, 'usuario')->confirmada())->create();
    $pantalla = fn () => $this->actingAs($dueno)->get(route('boletos.digital', $boleto))->assertOk();

    $pantalla()->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('boletos/Digital')
        ->where('boleto.vigencia.estado', 'Vigente')
        ->where('boleto.qr', fn (string $svg) => str_starts_with($svg, '<svg')));

    $boleto->reserva->viaje->update(['estado_viaje' => 'Cancelado']);
    $pantalla()->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('boleto.vigencia.estado', 'ViajeCancelado'));

    $boleto->update(['estado_boleto' => 'Anulado']);
    $pantalla()->assertInertia(fn (AssertableInertia $pagina) => $pagina->where('boleto.qr', null));

    $this->actingAs(Usuario::factory()->create())->get(route('boletos.digital', $boleto))->assertForbidden();
    $this->actingAs(Usuario::factory()->create())->get(route('boletos.pdf', $boleto))->assertForbidden();
});

it('opens a guest ticket only with the signed link of its own order', function () {
    $reserva = ordenPagada();
    $boleto = $reserva->boletos()->sole();
    $ajeno = Boleto::factory()->create();

    $this->get($reserva->urlInvitado('ordenes.boletos.show', ['boleto' => $boleto->uuid]))->assertOk();
    $this->get($reserva->urlInvitado('ordenes.boletos.pdf', ['boleto' => $boleto->uuid]))->assertOk();
    $this->get(route('ordenes.boletos.show', [$reserva, $boleto->uuid]))->assertForbidden();
    $this->get($reserva->urlInvitado('ordenes.boletos.show', ['boleto' => $ajeno->uuid]))->assertNotFound();
});

it('downloads the ticket as a PDF and takes away the QR once it is void', function () {
    $boleto = Boleto::factory()->create();
    $this->actingAs(Usuario::factory()->conPermisos(['boletos.ver'])->create());
    $descargar = fn () => $this->get(route('boletos.pdf', $boleto))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', "attachment; filename=\"boleto-{$boleto->codigo_boleto}.pdf\"")
        ->getContent();

    expect($descargar())->toStartWith('%PDF-')->toContain($boleto->uuid)->not->toContain('Sin validez para abordar.');

    $boleto->update(['estado_boleto' => 'Anulado']);

    expect($descargar())->toContain('Sin validez para abordar.');
});

it('finds a ticket by its code, UUID, document, booking or QR', function (string $dato) {
    $boleto = Boleto::factory()->create()->refresh();
    Boleto::factory()->create();
    $termino = match ($dato) {
        'codigo' => Str::lower($boleto->codigo_boleto),
        'uuid' => $boleto->uuid,
        'documento' => $boleto->pasajero->identificacion,
        'reserva' => $boleto->reserva->codigo_reserva,
        'qr' => FirmaBoleto::contenidoQr($boleto),
    };

    $this->actingAs(Usuario::factory()->conPermisos(['boletos.ver'])->create())
        ->getJson(route('boletos.index', ['buscar' => $termino]))
        ->assertOk()
        ->assertJsonCount(1)
        ->assertJsonPath('0.id_boleto', $boleto->id_boleto);
})->with(['codigo', 'uuid', 'documento', 'reserva', 'qr']);

it('never shows a traveller the ticket of someone else', function () {
    $ajeno = Boleto::factory()->create()->refresh();

    $this->actingAs(Usuario::factory()->create())
        ->getJson(route('boletos.index', ['buscar' => $ajeno->uuid]))
        ->assertOk()
        ->assertJsonCount(0);
});
