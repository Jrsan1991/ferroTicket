<?php

use App\Actions\Abordaje\AbordarBoleto;
use App\Models\IncidenciaOperativa;
use App\Models\Notificacion;
use App\Models\NotificacionEnviada;
use App\Models\Reembolso;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
});

function jefeDeOperacion(): Usuario
{
    return Usuario::factory()->conPermisos(['incidencias.ver', 'incidencias.crear', 'incidencias.editar', 'incidencias.eliminar', 'notificaciones.enviar', 'viajes.editar'])->create();
}

/**
 * @param  array<string, mixed>  $datos
 */
function reportarEnViaje(Viaje $viaje, array $datos = [], ?Usuario $quien = null): TestResponse
{
    return test()->actingAs($quien ?? jefeDeOperacion())->postJson(route('incidencias.store'), [
        'id_viaje' => $viaje->id_viaje,
        'tipo_incidencia' => 'Mecanica',
        'descripcion' => 'Falla en la locomotora',
        'nivel_gravedad' => 'Critica',
        'tipo_contingencia' => 'Cancelacion',
        ...$datos,
    ]);
}

it('cancels the departure, identifies the affected tickets and tells every order', function () {
    $viaje = viajeEnVenta();
    $primera = ordenPagada($viaje);
    $segunda = ordenPagada($viaje);
    $cliente = Usuario::factory()->create();
    $segunda->update(['id_usuario' => $cliente->id_usuario]);

    reportarEnViaje($viaje)
        ->assertCreated()
        ->assertJsonPath('tipo_contingencia', 'Cancelacion')
        ->assertJsonPath('afectados', ['boletos' => 2, 'ordenes' => 2, 'sin_correo' => 0]);

    $incidencia = IncidenciaOperativa::sole();
    $alertas = NotificacionEnviada::where('tipo', 'Alerta')->get();

    expect($viaje->refresh()->estado_viaje)->toBe('Cancelado')
        ->and($incidencia->boletosAfectados()->count())->toBe(2)
        ->and($alertas)->toHaveCount(2)
        ->and($alertas->pluck('estado')->unique()->all())->toBe(['Enviado'])
        ->and($alertas->pluck('id_incidencia')->unique()->all())->toBe([$incidencia->id_incidencia])
        ->and(Notificacion::where('id_usuario', $cliente->id_usuario)->where('tipo', 'Incidencia')->count())->toBe(1);

    $html = (string) correoConAsunto('Tu viaje fue cancelado')->getHtmlBody();

    expect($html)->toContain('Se canceló')
        ->toContain('Falla en la locomotora')
        ->toContain('cambiar tu boleto a otra salida sin costo')
        ->toContain('pedir la devolución')
        ->toContain($segunda->codigo_reserva)
        ->and($primera->codigo_reserva)->not->toBe($segunda->codigo_reserva);
});

it('counts apart the orders that have no address to write to', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenPagada($viaje);
    $reserva->update(['correo_contacto' => null, 'telefono_contacto' => '0990000000']);

    reportarEnViaje($viaje)->assertCreated()->assertJsonPath('afectados', ['boletos' => 1, 'ordenes' => 1, 'sin_correo' => 1]);

    expect(NotificacionEnviada::where('tipo', 'Alerta')->count())->toBe(0);

    $this->actingAs(jefeDeOperacion())
        ->get(route('incidencias.show', IncidenciaOperativa::sole()))
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->where('ordenes.0.contacto', null)
            ->where('ordenes.0.telefono', '0990000000'));
});

it('announces a delay with its minutes and leaves the departure on sale', function () {
    $viaje = viajeEnVenta();
    ordenPagada($viaje);

    reportarEnViaje($viaje, ['tipo_contingencia' => 'Retraso', 'minutos_retraso' => 45])->assertCreated();

    expect($viaje->refresh()->estado_viaje)->toBe('Programado')
        ->and((string) correoConAsunto('Tu viaje sale con retraso')->getHtmlBody())->toContain('45 minutos de retraso');
});

it('only tells passengers about other news when asked to', function () {
    $viaje = viajeEnVenta();
    ordenPagada($viaje);

    reportarEnViaje($viaje, ['tipo_contingencia' => 'Novedad'])->assertCreated()->assertJsonPath('afectados', null);

    expect(NotificacionEnviada::where('tipo', 'Alerta')->count())->toBe(0);

    reportarEnViaje($viaje, ['tipo_contingencia' => 'Novedad', 'notificar_pasajeros' => true])
        ->assertCreated()
        ->assertJsonPath('afectados.ordenes', 1);

    expect(NotificacionEnviada::where('tipo', 'Alerta')->count())->toBe(1);
});

it('requires the trip and the minutes a contingency needs', function () {
    reportarEnViaje(viajeEnVenta(), ['id_viaje' => null])->assertJsonValidationErrorFor('id_viaje');
    reportarEnViaje(viajeEnVenta(), ['tipo_contingencia' => 'Retraso'])->assertJsonValidationErrorFor('minutos_retraso');
    reportarEnViaje(viajeEnVenta(10, ['estado_viaje' => 'Finalizado']))->assertJsonValidationErrorFor('id_viaje');
    reportarEnViaje(viajeEnVenta(10, ['estado_viaje' => 'Cancelado']), ['tipo_contingencia' => 'Retraso', 'minutos_retraso' => 10])
        ->assertJsonValidationErrorFor('id_viaje');

    expect(IncidenciaOperativa::count())->toBe(0);
});

it('asks for the permission each consequence needs', function () {
    $viaje = viajeEnVenta();
    $soloReporta = Usuario::factory()->conPermisos(['incidencias.crear'])->create();
    $sinViajes = Usuario::factory()->conPermisos(['incidencias.crear', 'notificaciones.enviar'])->create();

    reportarEnViaje($viaje, ['tipo_contingencia' => 'Retraso', 'minutos_retraso' => 10], $soloReporta)->assertForbidden();
    reportarEnViaje($viaje, [], $sinViajes)->assertForbidden();
    reportarEnViaje($viaje, ['tipo_contingencia' => 'Novedad'], $soloReporta)->assertCreated();

    expect($viaje->refresh()->estado_viaje)->toBe('Programado');
});

it('lets an affected passenger move to another departure even at a different fare', function () {
    $viaje = viajeEnVenta();
    $destino = Viaje::factory()->create([
        'id_ruta' => $viaje->id_ruta,
        'capacidad_total' => 10,
        'asientos_disponibles' => 10,
        'fecha_hora_salida' => now()->addDays(5),
        'fecha_hora_llegada' => null,
    ]);
    $boleto = ordenPagada($viaje)->boletos()->sole()->refresh();
    reportarEnViaje($viaje)->assertCreated();

    $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create())
        ->postJson(route('boletos.reprogramacion.store', $boleto), [
            'id_viaje' => $destino->id_viaje,
            'motivo' => 'Viaje cancelado',
        ])
        ->assertCreated()
        ->assertJsonPath('id_viaje', $destino->id_viaje)
        ->assertJsonPath('estado_boleto', 'Emitido');

    $this->actingAs(jefeDeOperacion())
        ->get(route('incidencias.show', IncidenciaOperativa::sole()))
        ->assertInertia(fn (AssertableInertia $pagina) => $pagina
            ->component('incidencias/Show')
            ->where('ordenes.0.por_devolver', false)
            ->where('ordenes.0.boletos.0.estado_boleto', 'Reprogramado'));
});

it('voids the affected tickets of an order and asks finance for its money back', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenPagada($viaje);
    reportarEnViaje($viaje)->assertCreated();
    $incidencia = IncidenciaOperativa::sole();
    $boleteria = Usuario::factory()->conPermisos(['pagos.editar', 'boletos.anular'])->create();

    $this->actingAs($boleteria)
        ->postJson(route('incidencias.reembolsos', $incidencia), ['id_reserva' => $reserva->id_reserva])
        ->assertCreated();

    $reembolso = Reembolso::sole();

    expect($reserva->boletos()->sole()->estado_boleto)->toBe('Anulado')
        ->and($reembolso->estado)->toBe(Reembolso::PENDIENTE)
        ->and((float) $reembolso->monto)->toBe((float) $reserva->monto_total)
        ->and($reembolso->motivo)->toStartWith('Cancelación del viaje');

    $this->actingAs($boleteria)
        ->postJson(route('incidencias.reembolsos', $incidencia), ['id_reserva' => $reserva->id_reserva])
        ->assertJsonValidationErrorFor('id_reserva');

    expect(Reembolso::count())->toBe(1);
});

it('refunds only cancellations and only to who may void and ask for money back', function () {
    $viaje = viajeEnVenta();
    $reserva = ordenPagada($viaje);
    reportarEnViaje($viaje, ['tipo_contingencia' => 'Retraso', 'minutos_retraso' => 30])->assertCreated();
    $incidencia = IncidenciaOperativa::sole();
    $datos = ['id_reserva' => $reserva->id_reserva];

    $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar'])->create())
        ->postJson(route('incidencias.reembolsos', $incidencia), $datos)
        ->assertForbidden();
    $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar', 'boletos.anular'])->create())
        ->postJson(route('incidencias.reembolsos', $incidencia), $datos)
        ->assertStatus(409);

    expect(Reembolso::count())->toBe(0);
});

it('leaves the same record and notice when the trip is cancelled from the schedule', function () {
    $viaje = viajeEnVenta();
    ordenPagada($viaje);

    $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
        ->patchJson(route('viajes.update', $viaje), ['estado_viaje' => 'Cancelado'])
        ->assertSuccessful();

    $incidencia = IncidenciaOperativa::sole();

    expect($incidencia->tipo_contingencia)->toBe('Cancelacion')
        ->and($incidencia->boletosAfectados()->count())->toBe(1)
        ->and(NotificacionEnviada::where('tipo', 'Alerta')->count())->toBe(1);
});

it('records nothing when a trip without tickets is cancelled from the schedule', function () {
    $viaje = viajeEnVenta();

    $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
        ->patchJson(route('viajes.update', $viaje), ['estado_viaje' => 'Cancelado'])
        ->assertSuccessful();

    expect(IncidenciaOperativa::count())->toBe(0);
});

it('keeps an incident that already reached passengers', function () {
    $viaje = viajeEnVenta();
    ordenPagada($viaje);
    reportarEnViaje($viaje)->assertCreated();
    $incidencia = IncidenciaOperativa::sole();
    $jefe = jefeDeOperacion();

    $this->actingAs($jefe)->deleteJson(route('incidencias.destroy', $incidencia))->assertStatus(409);
    $this->actingAs($jefe)
        ->patchJson(route('incidencias.update', $incidencia), ['id_viaje' => viajeEnVenta()->id_viaje])
        ->assertJsonValidationErrorFor('id_viaje');
    $this->actingAs($jefe)
        ->patchJson(route('incidencias.update', $incidencia), ['estado_incidencia' => 'Resuelta', 'acciones' => 'Se devolvió el dinero'])
        ->assertSuccessful();

    expect($incidencia->refresh()->acciones)->toBe('Se devolvió el dinero')
        ->and($incidencia->fecha_resolucion)->not->toBeNull();
});

it('shows who travels in each wagon and who already boarded', function () {
    $viaje = viajeEnVenta();
    $abordado = ordenPagada($viaje)->boletos()->sole()->refresh();
    $pendiente = ordenPagada($viaje)->boletos()->sole()->refresh();
    $control = Usuario::factory()->conPermisos(['validaciones.ver', 'validaciones.registrar'])->create();

    $this->travelTo($viaje->fecha_hora_salida->subHour());
    app(AbordarBoleto::class)($abordado, $control, estacion: 'Ibarra');

    $respuesta = $this->actingAs($control)->getJson(route('viajes.manifiesto', $viaje))->assertOk();
    $pasajeros = collect($respuesta->json('pasajeros'))->keyBy('id_boleto');

    expect($pasajeros)->toHaveCount(2)
        ->and($pasajeros[$abordado->id_boleto]['abordado_en'])->not->toBeNull()
        ->and($pasajeros[$abordado->id_boleto]['estacion'])->toBe('Ibarra')
        ->and($pasajeros[$pendiente->id_boleto]['abordado_en'])->toBeNull()
        ->and($pasajeros[$pendiente->id_boleto]['vagon'])->toBe(1)
        ->and($pasajeros[$pendiente->id_boleto]['documento'])->toStartWith('••••')->toHaveLength(8);

    $this->actingAs($control)->get(route('viajes.manifiesto', $viaje))->assertInertia(fn (AssertableInertia $pagina) => $pagina
        ->component('viajes/Manifiesto')
        ->has('pasajeros', 2)
        ->where('permisos.reportar', false));
});

it('keeps the manifest from people who neither operate nor control the trip', function () {
    $viaje = viajeEnVenta();

    $this->actingAs(Usuario::factory()->create())->getJson(route('viajes.manifiesto', $viaje))->assertForbidden();
    $this->actingAs(Usuario::factory()->conPermisos(['boletos.ver'])->create())->getJson(route('viajes.manifiesto', $viaje))->assertForbidden();
});
