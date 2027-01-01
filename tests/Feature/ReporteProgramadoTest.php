<?php

use App\Models\BitacoraAuditoria;
use App\Models\EjecucionReporte;
use App\Models\ReporteProgramado;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mime\Email;

beforeEach(function () {
    // Miércoles 10 de marzo de 2027, 08:00 en Ecuador.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 08:00', 'America/Guayaquil'));
    $this->gestor = Usuario::factory()->conPermisos(['reportes.ver', 'reportes.exportar'])->create();
});

/**
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function programacion(array $cambios = []): array
{
    return [
        'nombre' => 'Ventas del día',
        'frecuencia' => 'diaria',
        'hora' => '07:00',
        'formato' => 'pdf',
        'destinatarios' => ['gerencia@example.com'],
        ...$cambios,
    ];
}

function horaEcuador(?DateTimeInterface $fecha): ?string
{
    return $fecha === null ? null : CarbonImmutable::instance($fecha)->setTimezone('America/Guayaquil')->format('Y-m-d H:i');
}

/**
 * @return list<Email>
 */
function correosEnviados(): array
{
    return app('mailer')->getSymfonyTransport()->messages()
        ->map(fn ($enviado) => $enviado->getOriginalMessage())
        ->values()
        ->all();
}

it('schedules the next delivery in Ecuador time according to the frequency', function (array $cambios, string $cron, string $siguiente) {
    $this->actingAs($this->gestor)
        ->postJson(route('reportes.programados.store'), programacion($cambios))
        ->assertCreated();

    $programado = ReporteProgramado::sole();

    expect($programado->expresion_cron)->toBe($cron)
        ->and(horaEcuador($programado->proximo_envio_en))->toBe($siguiente)
        ->and($programado->id_usuario)->toBe($this->gestor->id_usuario)
        ->and(BitacoraAuditoria::where('entidad', 'ReporteProgramado')->where('accion', 'Crear')->exists())->toBeTrue();
})->with([
    'diaria, hora ya pasada' => [[], '0 7 * * *', '2027-03-11 07:00'],
    'diaria, hora por venir' => [['hora' => '18:30'], '30 18 * * *', '2027-03-10 18:30'],
    'semanal en lunes' => [['frecuencia' => 'semanal', 'dia_semana' => 1], '0 7 * * 1', '2027-03-15 07:00'],
    'semanal en domingo' => [['frecuencia' => 'semanal', 'dia_semana' => 7], '0 7 * * 0', '2027-03-14 07:00'],
    'mensual' => [['frecuencia' => 'mensual', 'dia_mes' => 5], '0 7 5 * *', '2027-04-05 07:00'],
]);

it('validates the schedule', function (array $cambios, string $campo) {
    $this->actingAs($this->gestor)
        ->postJson(route('reportes.programados.store'), programacion($cambios))
        ->assertJsonValidationErrorFor($campo);

    expect(ReporteProgramado::count())->toBe(0);
})->with([
    'sin destinatarios' => [['destinatarios' => []], 'destinatarios'],
    'correo inválido' => [['destinatarios' => ['no-es-un-correo']], 'destinatarios.0'],
    'correo repetido' => [['destinatarios' => ['a@example.com', 'A@example.com']], 'destinatarios.0'],
    'once destinatarios' => [['destinatarios' => array_map(fn (int $n): string => "persona{$n}@example.com", range(1, 11))], 'destinatarios'],
    'semanal sin día' => [['frecuencia' => 'semanal'], 'dia_semana'],
    'día de mes que no existe siempre' => [['frecuencia' => 'mensual', 'dia_mes' => 31], 'dia_mes'],
    'formato desconocido' => [['formato' => 'doc'], 'formato'],
    'hora imposible' => [['hora' => '25:00'], 'hora'],
]);

it('sends what is due with the report attached and notes who received it', function () {
    venderPasajeros(viajeEnVenta(), [datosPasajero(), datosPasajero()]);
    $programado = ReporteProgramado::factory()->create([
        'id_usuario' => $this->gestor->id_usuario,
        'destinatarios' => ['gerencia@example.com', 'finanzas@example.com'],
    ]);
    // El reporte diario cubre el día anterior: la venta es de ayer.
    $this->travel(1)->days();
    $antes = count(correosEnviados());

    expect(Artisan::call('reportes:enviar'))->toBe(0);

    $correos = array_slice(correosEnviados(), $antes);
    $ejecucion = EjecucionReporte::sole();

    expect($correos)->toHaveCount(2)
        ->and($correos[0]->getSubject())->toBe('Ventas del día: 10/03/2027 - Tren de la Libertad')
        ->and($correos[0]->getTo()[0]->getAddress())->toBe('gerencia@example.com')
        ->and($correos[1]->getTo()[0]->getAddress())->toBe('finanzas@example.com')
        ->and($correos[0]->getAttachments()[0]->getFilename())->toBe('reporte-ferroticket_2027-03-10_2027-03-10.pdf')
        ->and($correos[0]->getAttachments()[0]->getBody())->toStartWith('%PDF-')->toContain(textoPdf('20,00'))
        ->and($ejecucion->estado)->toBe(EjecucionReporte::ENVIADO)
        ->and($ejecucion->periodo_desde->toDateString())->toBe('2027-03-10')
        ->and($ejecucion->huella)->toBe(hash('sha256', $correos[1]->getAttachments()[0]->getBody()))
        ->and($ejecucion->entregas[0]['enviado_en'])->not->toBeNull()
        ->and($ejecucion->entregas[0]['id_mensaje'])->not->toBeNull()
        ->and($programado->refresh()->ultimo_envio_en)->not->toBeNull()
        ->and(horaEcuador($programado->proximo_envio_en))->toBe('2027-03-12 07:00')
        ->and(BitacoraAuditoria::where('accion', 'Enviar')->sole()->valores_nuevos['destinatarios'])->toBe(2);

    // Una segunda pasada en el mismo momento no repite nada.
    Artisan::call('reportes:enviar');

    expect(correosEnviados())->toHaveCount($antes + 2);
});

it('covers the last seven days or the previous month according to the frequency', function (string $frecuencia, string $desde, string $hasta) {
    ReporteProgramado::factory()->create(['id_usuario' => $this->gestor->id_usuario, 'frecuencia' => $frecuencia, 'formato' => 'json']);

    Artisan::call('reportes:enviar');

    expect(EjecucionReporte::sole())
        ->periodo_desde->toDateString()->toBe($desde)
        ->periodo_hasta->toDateString()->toBe($hasta);
})->with([
    ['diaria', '2027-03-09', '2027-03-09'],
    ['semanal', '2027-03-03', '2027-03-09'],
    ['mensual', '2027-02-01', '2027-02-28'],
]);

it('retries with growing waits when the mail server rejects, and gives up at the limit', function () {
    ReporteProgramado::factory()->create(['id_usuario' => $this->gestor->id_usuario]);
    servidorDeCorreoCaido();

    Artisan::call('reportes:enviar');

    $ejecucion = EjecucionReporte::sole();
    expect($ejecucion)
        ->estado->toBe(EjecucionReporte::PENDIENTE)
        ->intentos->toBe(1)
        ->error->toContain('no responde')
        ->and($ejecucion->proximo_intento_en->equalTo(now()->addMinutes(2)))->toBeTrue()
        ->and($ejecucion->entregas[0]['enviado_en'])->toBeNull();

    // El servidor vuelve a responder.
    config(['mail.default' => 'array']);
    $this->travel(3)->minutes();
    Artisan::call('reportes:enviar');

    expect($ejecucion->refresh())
        ->estado->toBe(EjecucionReporte::ENVIADO)
        ->intentos->toBe(2)
        ->error->toBeNull();

    // Y si no vuelve, se rinde al llegar al máximo.
    servidorDeCorreoCaido();
    config(['ferrocarril.max_intentos_avisos' => 2]);
    $this->travel(1)->days();
    Artisan::call('reportes:enviar');
    $this->travel(5)->minutes();
    Artisan::call('reportes:enviar');

    expect(EjecucionReporte::latest('id_ejecucion')->first())
        ->estado->toBe(EjecucionReporte::FALLIDO)
        ->intentos->toBe(2)
        ->proximo_intento_en->toBeNull();
});

it('does not retry while the schedule is paused', function () {
    $programado = ReporteProgramado::factory()->create(['id_usuario' => $this->gestor->id_usuario]);
    servidorDeCorreoCaido();
    Artisan::call('reportes:enviar');

    $this->actingAs($this->gestor)
        ->patchJson(route('reportes.programados.estado', $programado), ['activo' => false])
        ->assertOk();
    config(['mail.default' => 'array']);
    $this->travel(1)->hours();
    Artisan::call('reportes:enviar');

    expect(EjecucionReporte::sole()->estado)->toBe(EjecucionReporte::PENDIENTE)
        ->and(correosEnviados())->toBeEmpty();

    $this->patchJson(route('reportes.programados.estado', $programado), ['activo' => true])->assertOk();
    Artisan::call('reportes:enviar');

    expect(EjecucionReporte::sole()->estado)->toBe(EjecucionReporte::ENVIADO);
});

it('pauses the schedule when its author can no longer export', function (string $cambio) {
    $programado = ReporteProgramado::factory()->create(['id_usuario' => $this->gestor->id_usuario]);

    match ($cambio) {
        'sin permiso' => $this->gestor->rol->update(['permisos' => ['reportes.ver']]),
        'cuenta inactiva' => $this->gestor->desactivar('Salió de la empresa'),
    };
    Artisan::call('reportes:enviar');

    expect($programado->refresh())
        ->activo->toBeFalse()
        ->proximo_envio_en->toBeNull()
        ->and(EjecucionReporte::sole()->estado)->toBe(EjecucionReporte::FALLIDO)
        ->and(correosEnviados())->toBeEmpty();
})->with(['sin permiso', 'cuenta inactiva']);

it('lets a schedule be edited, sent at once, paused, resumed and removed', function () {
    $programado = ReporteProgramado::factory()->create([
        'id_usuario' => $this->gestor->id_usuario,
        'proximo_envio_en' => now()->addDay(),
    ]);
    $this->actingAs($this->gestor);

    $this->putJson(route('reportes.programados.update', $programado), programacion(['hora' => '21:00', 'formato' => 'xlsx']))
        ->assertOk();
    expect(horaEcuador($programado->refresh()->proximo_envio_en))->toBe('2027-03-10 21:00')
        ->and($programado->formato)->toBe('xlsx');

    // Enviar ahora no mueve el horario.
    $this->postJson(route('reportes.programados.enviar', $programado))
        ->assertOk()
        ->assertJsonPath('estado', EjecucionReporte::ENVIADO);
    expect(horaEcuador($programado->refresh()->proximo_envio_en))->toBe('2027-03-10 21:00');

    $this->patchJson(route('reportes.programados.estado', $programado), ['activo' => false])->assertOk();
    expect($programado->refresh()->proximo_envio_en)->toBeNull();

    $this->patchJson(route('reportes.programados.estado', $programado), ['activo' => true])->assertOk();
    expect(horaEcuador($programado->refresh()->proximo_envio_en))->toBe('2027-03-10 21:00');

    $this->get(route('reportes.programados.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('reportes/Programados')
            ->has('programados', 1)
            ->has('historial', 1));

    $this->deleteJson(route('reportes.programados.destroy', $programado))->assertNoContent();
    expect(ReporteProgramado::count())->toBe(0)
        ->and(EjecucionReporte::count())->toBe(0);
});

it('is only for who may export reports', function () {
    $programado = ReporteProgramado::factory()->create();
    $this->actingAs(Usuario::factory()->conPermisos(['reportes.ver'])->create());

    $this->getJson(route('reportes.programados.index'))->assertForbidden();
    $this->postJson(route('reportes.programados.store'), programacion())->assertForbidden();
    $this->putJson(route('reportes.programados.update', $programado), programacion())->assertForbidden();
    $this->patchJson(route('reportes.programados.estado', $programado), ['activo' => false])->assertForbidden();
    $this->postJson(route('reportes.programados.enviar', $programado))->assertForbidden();
    $this->deleteJson(route('reportes.programados.destroy', $programado))->assertForbidden();
});
