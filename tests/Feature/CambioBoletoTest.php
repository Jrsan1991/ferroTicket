<?php

use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\CambioBoleto;
use App\Models\Reembolso;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
});

/**
 * Otra salida de la misma ruta, con todos sus asientos libres.
 *
 * @param  array<string, mixed>  $atributos
 */
function otraSalida(Viaje $viaje, int $dias = 5, array $atributos = []): Viaje
{
    return Viaje::factory()->create([
        'id_ruta' => $viaje->id_ruta,
        'capacidad_total' => 10,
        'asientos_disponibles' => 10,
        'fecha_hora_salida' => now()->addDays($dias),
        'fecha_hora_llegada' => null,
        ...$atributos,
    ]);
}

/**
 * El cambio de fecha tal como lo pide el operador de boletería.
 */
function pedirCambio(Boleto $boleto, Viaje $destino, ?Usuario $operador = null): TestResponse
{
    return test()->actingAs($operador ?? Usuario::factory()->conPermisos(['boletos.anular'])->create())
        ->postJson(route('boletos.reprogramacion.store', $boleto), [
            'id_viaje' => $destino->id_viaje,
            'motivo' => 'El pasajero cambió de planes',
        ]);
}

function boletoPagado(Viaje $viaje): Boleto
{
    return ordenPagada($viaje)->boletos()->sole()->refresh();
}

it('replaces the ticket with one for the new departure, leaving a single valid QR', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    $anterior = boletoPagado($viaje);
    $qrAnterior = FirmaBoleto::contenidoQr($anterior);

    pedirCambio($anterior, $destino)
        ->assertCreated()
        ->assertJsonPath('estado_boleto', 'Emitido')
        ->assertJsonPath('id_viaje', $destino->id_viaje);

    $nuevo = Boleto::latest('id_boleto')->firstOrFail();

    expect($anterior->refresh()->estado_boleto)->toBe('Reprogramado')
        ->and($nuevo->id_pasajero)->toBe($anterior->id_pasajero)
        ->and($nuevo->codigo_boleto)->not->toBe($anterior->codigo_boleto)
        ->and($nuevo->uuid)->not->toBe($anterior->uuid)
        ->and($nuevo->precio)->toBe($anterior->precio)
        ->and($nuevo->asiento->id_viaje)->toBe($destino->id_viaje)
        ->and($anterior->asiento)->toBeNull()
        ->and($viaje->refresh()->asientos_disponibles)->toBe(10)
        ->and($destino->refresh()->asientos_disponibles)->toBe(9);

    // En el andén el QR anterior ya no embarca y el nuevo sí.
    $this->travelTo($destino->fecha_hora_salida->copy()->subHour());
    $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create());
    $validar = fn (string $qr) => $this->postJson(route('validaciones.store'), ['codigo_boleto' => $qr, 'estacion' => 'Ibarra']);

    $validar($qrAnterior)->assertCreated()->assertJsonPath('observacion', 'El boleto está en estado Reprogramado.');
    $validar(FirmaBoleto::contenidoQr($nuevo->refresh()))->assertCreated()->assertJsonPath('resultado', 'Aprobado');
});

it('records what the ticket was before and what replaced it', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    $anterior = boletoPagado($viaje);
    $asiento = $anterior->asiento->numero;
    $operador = Usuario::factory()->conPermisos(['boletos.anular'])->create();

    pedirCambio($anterior, $destino, $operador)->assertCreated();

    $cambio = CambioBoleto::sole();
    $nuevo = Boleto::latest('id_boleto')->firstOrFail();

    expect($cambio->only(['id_boleto', 'id_boleto_nuevo', 'tipo', 'motivo']))->toEqual([
        'id_boleto' => $anterior->id_boleto,
        'id_boleto_nuevo' => $nuevo->id_boleto,
        'tipo' => CambioBoleto::REPROGRAMACION,
        'motivo' => 'El pasajero cambió de planes',
    ])->and($cambio->only(['estado_anterior', 'estado_nuevo', 'codigo_anterior', 'codigo_nuevo']))->toEqual([
        'estado_anterior' => 'Emitido',
        'estado_nuevo' => 'Reprogramado',
        'codigo_anterior' => $anterior->codigo_boleto,
        'codigo_nuevo' => $nuevo->codigo_boleto,
    ])->and($cambio->only(['id_viaje_anterior', 'id_viaje_nuevo', 'id_usuario']))->toEqual([
        'id_viaje_anterior' => $viaje->id_viaje,
        'id_viaje_nuevo' => $destino->id_viaje,
        'id_usuario' => $operador->id_usuario,
    ])->and($cambio->asiento_anterior)->toContain((string) $asiento)
        ->and($cambio->asiento_nuevo)->not->toBeNull();
});

it('never lets the database hold two valid tickets for one passenger', function () {
    $boleto = Boleto::factory()->create();
    $copia = $boleto->replicate(['uuid', 'firma', 'codigo_boleto']);
    $copia->codigo_boleto = Boleto::generarCodigo();

    expect(fn () => $copia->save())->toThrow(QueryException::class);
});

it('rejects a departure the ticket cannot move to, leaving everything as it was', function (string $caso, string $campo, string $mensaje) {
    $viaje = viajeEnVenta();
    $anterior = boletoPagado($viaje);
    $destino = match ($caso) {
        'misma salida' => $viaje,
        'otra ruta' => otraSalida($viaje, atributos: ['id_ruta' => RutaFerroviaria::factory()->create()->id_ruta]),
        'sin asientos' => tap(otraSalida($viaje, atributos: ['capacidad_total' => 1, 'asientos_disponibles' => 1]), function (Viaje $lleno): void {
            $lleno->asientos()->update(['estado' => 'Vendido']);
        }),
        'cancelada' => otraSalida($viaje, atributos: ['estado_viaje' => 'Cancelado']),
        'ya partió' => otraSalida($viaje, -1),
        'otra tarifa' => tap(otraSalida($viaje), function (Viaje $caro): void {
            Tarifa::factory()->create([
                'id_ruta' => $caro->id_ruta,
                'precio' => 15,
                'fecha_inicio_vigencia' => now()->addDays(4)->toDateString(),
            ]);
        }),
    };

    pedirCambio($anterior, $destino)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$campo => $mensaje]);

    expect($anterior->refresh()->estado_boleto)->toBe('Emitido')
        ->and(Boleto::count())->toBe(1)
        ->and(CambioBoleto::count())->toBe(0);
})->with([
    'the same departure' => ['misma salida', 'id_viaje', 'distinta'],
    'another route' => ['otra ruta', 'id_viaje', 'misma ruta'],
    'a full train' => ['sin asientos', 'pasajeros', 'asiento'],
    'a cancelled departure' => ['cancelada', 'id_viaje', 'no admite'],
    'a departure already gone' => ['ya partió', 'id_viaje', 'no admite'],
    'a different fare' => ['otra tarifa', 'id_viaje', 'tarifa'],
]);

it('moves the ticket at no extra cost when the original departure will not run', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    Tarifa::factory()->create(['id_ruta' => $viaje->id_ruta, 'precio' => 15, 'fecha_inicio_vigencia' => now()->addDays(4)->toDateString()]);
    $anterior = boletoPagado($viaje);
    $viaje->update(['estado_viaje' => 'Cancelado']);

    pedirCambio($anterior, $destino)->assertCreated()->assertJsonPath('precio', $anterior->precio);
});

it('only reschedules a ticket that is still valid', function (string $estado) {
    $viaje = viajeEnVenta();
    $anterior = boletoPagado($viaje);
    DB::table('boletos')->where('id_boleto', $anterior->id_boleto)->update(['estado_boleto' => $estado]);

    pedirCambio($anterior, otraSalida($viaje))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['boleto' => $estado]);
})->with(['Usado', 'Anulado', 'Reprogramado']);

it('requires the reason and the permission to reschedule', function () {
    $viaje = viajeEnVenta();
    $anterior = boletoPagado($viaje);
    $destino = otraSalida($viaje);
    $ruta = route('boletos.reprogramacion.store', $anterior);

    $this->actingAs(Usuario::factory()->conPermisos(['boletos.ver'])->create())
        ->postJson($ruta, ['id_viaje' => $destino->id_viaje, 'motivo' => 'Cambio de planes'])
        ->assertForbidden();

    $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
        ->postJson($ruta, ['id_viaje' => $destino->id_viaje])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('motivo');

    expect($anterior->refresh()->estado_boleto)->toBe('Emitido');
});

it('records the reason when a ticket is voided', function () {
    $boleto = boletoPagado(viajeEnVenta());
    $operador = Usuario::factory()->conPermisos(['boletos.anular'])->create();

    $this->actingAs($operador)
        ->patchJson(route('boletos.update', $boleto), ['estado_boleto' => 'Anulado', 'motivo' => 'Viajero enfermo'])
        ->assertOk();

    expect(CambioBoleto::sole()->only(['tipo', 'motivo', 'estado_nuevo', 'id_boleto_nuevo', 'id_usuario']))->toEqual([
        'tipo' => CambioBoleto::ANULACION,
        'motivo' => 'Viajero enfermo',
        'estado_nuevo' => 'Anulado',
        'id_boleto_nuevo' => null,
        'id_usuario' => $operador->id_usuario,
    ]);
});

it('records every ticket voided by cancelling its order, including the moved ones', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    $anterior = boletoPagado($viaje);
    $operador = Usuario::factory()->conPermisos(['boletos.anular', 'reservas.editar'])->create();
    pedirCambio($anterior, $destino, $operador)->assertCreated();

    $anterior->reserva->refresh()->cancelar();

    $nuevo = Boleto::latest('id_boleto')->firstOrFail();
    $anulacion = CambioBoleto::where('tipo', CambioBoleto::ANULACION)->sole();

    expect($nuevo->estado_boleto)->toBe('Anulado')
        ->and($anterior->refresh()->estado_boleto)->toBe('Reprogramado')
        ->and($anulacion->id_boleto)->toBe($nuevo->id_boleto)
        ->and($destino->refresh()->asientos_disponibles)->toBe(10)
        ->and(Reembolso::count())->toBeLessThanOrEqual(1);
});

it('counts the moved ticket on its new departure in the occupancy report', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    pedirCambio(boletoPagado($viaje), $destino)->assertCreated();

    expect(DB::table('reporte_boletos_ocupacion')->pluck('id_viaje')->all())->toEqual([$destino->id_viaje]);
});

it('keeps a departure that received moved tickets from being deleted', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    pedirCambio(boletoPagado($viaje), $destino)->assertCreated();

    $this->actingAs(Usuario::factory()->conPermisos(['viajes.eliminar'])->create())
        ->deleteJson(route('viajes.destroy', $destino))
        ->assertConflict();
});

it('offers the other departures of the route on the ticket page, with the change history', function () {
    $viaje = viajeEnVenta();
    $destino = otraSalida($viaje);
    $anterior = boletoPagado($viaje);
    $operador = Usuario::factory()->conPermisos(['boletos.ver', 'boletos.anular'])->create();

    $this->actingAs($operador)->get(route('boletos.show', $anterior))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('boletos/Show')
            ->where('puedeReprogramar', true)
            ->has('salidas', 1)
            ->where('salidas.0.id_viaje', $destino->id_viaje)
            ->where('salidas.0.motivo', null)
            ->has('cambios', 0));

    pedirCambio($anterior, $destino, $operador)->assertCreated();
    $nuevo = Boleto::latest('id_boleto')->firstOrFail();

    $this->actingAs($operador)->get(route('boletos.show', $nuevo))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('boleto.viaje.id_viaje', $destino->id_viaje)
            ->where('cambios.0.codigo_anterior', $anterior->codigo_boleto)
            ->where('cambios.0.operador', $operador->name));

    $this->actingAs($operador)->get(route('boletos.show', $anterior))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('puedeReprogramar', false)
            ->where('puedeAnular', false)
            ->has('salidas', 0)
            ->where('boleto.vigencia.estado', 'Reprogramado'));
});
