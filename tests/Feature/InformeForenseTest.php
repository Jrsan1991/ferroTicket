<?php

use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\ConsentimientoLopdp;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00', 'America/Guayaquil'));
    $this->auditor = usuarioConRol('Auditor');
});

/**
 * @param  array<string, mixed>  $filtros
 */
function descargarInforme(string $formato, array $filtros = []): TestResponse
{
    return test()->actingAs(test()->auditor)
        ->get(route('bitacora.informe', ['formato' => $formato, ...$filtros]))
        ->assertOk();
}

/**
 * @return list<list<string|null>>
 */
function filasCsv(string $contenido): array
{
    expect($contenido)->toStartWith("\xEF\xBB\xBF");

    $memoria = fopen('php://temp', 'r+');
    fwrite($memoria, substr($contenido, 3));
    rewind($memoria);
    $filas = [];

    while (($fila = fgetcsv($memoria, escape: '')) !== false) {
        $filas[] = $fila;
    }

    fclose($memoria);

    return $filas;
}

it('exports the traces, alerts and consents of the period as CSV, with values and seals', function () {
    $evento = BitacoraAuditoria::registrarEvento('Crear', 'Viaje', ['destino' => 'Salinas']);
    AlertaSeguridad::factory()->create();
    ConsentimientoLopdp::factory()->create(['aceptado_en' => now()]);

    $respuesta = descargarInforme('csv')
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->assertHeader('content-disposition', 'attachment; filename="informe-forense_2027-03-01_2027-03-10.csv"');
    $filas = filasCsv($respuesta->getContent());

    expect($filas[0][0])->toBe('Tipo')
        ->and($filas[1][4])->toBe('Cadena íntegra')
        ->and(array_column($filas, 0))->toContain('Alerta', 'Consentimiento');

    $fila = collect($filas)->first(fn (array $celdas): bool => $celdas[0] === 'Evento' && $celdas[5] === 'Viaje');

    expect($fila[10])->toContain('Salinas')
        ->and($fila[12])->toBe($evento->hash)
        ->and($fila[11])->toBe($evento->hash_anterior);
});

it('neutralizes what a spreadsheet would run as a formula', function () {
    BitacoraAuditoria::create(['accion' => 'Crear', 'entidad' => 'Viaje', 'user_agent' => '=1+1']);

    $navegadores = array_column(filasCsv(descargarInforme('csv')->getContent()), 8);

    expect($navegadores)->toContain("'=1+1")->not->toContain('=1+1');
});

it('exports the forensic report as a PDF with summary, evidence and verification', function () {
    $evento = BitacoraAuditoria::registrarEvento('Crear', 'Viaje', []);
    AlertaSeguridad::factory()->create();

    $pdf = descargarInforme('pdf')->assertHeader('content-type', 'application/pdf')->getContent();

    expect($pdf)->toStartWith('%PDF-')
        ->toContain('%%EOF')
        ->toContain(textoPdf('Informe de auditoría forense y cumplimiento LOPDP'))
        ->toContain(textoPdf('1. Resumen ejecutivo'))
        ->toContain(textoPdf('INTEGRIDAD VERIFICADA'))
        ->toContain(textoPdf('2. Alertas de seguridad'))
        ->toContain(textoPdf('3. Consentimientos de tratamiento de datos (LOPDP)'))
        ->toContain(textoPdf('4. Evidencias'))
        ->toContain(substr($evento->hash, 0, 16))
        ->toContain(textoPdf('5. Verificación'))
        ->toContain(textoPdf('10/03/2027 12:00'));
});

it('records the digest of each export, so a file can be checked later', function () {
    $contenido = descargarInforme('csv')->getContent();

    expect(BitacoraAuditoria::where('entidad', 'InformeForense')->sole()->valores_nuevos)
        ->toMatchArray(['formato' => 'csv', 'huella' => hash('sha256', $contenido)]);

    $archivo = tempnam(sys_get_temp_dir(), 'informe');
    file_put_contents($archivo, $contenido);
    expect(Artisan::call('auditoria:verificar', ['--archivo' => $archivo]))->toBe(0);

    file_put_contents($archivo, str_replace('íntegra', 'alterada', $contenido));
    expect(Artisan::call('auditoria:verificar', ['--archivo' => $archivo]))->toBe(1);

    unlink($archivo);
});

it('says so in the report when the chain is broken, and raises an alert', function () {
    $evento = BitacoraAuditoria::registrarEvento('Crear', 'Viaje', []);
    DB::unprepared('DROP TRIGGER bitacora_sin_cambios');
    DB::table('bitacora_auditoria')->where('id_bitacora', $evento->id_bitacora)->update(['accion' => 'Nada']);

    expect(descargarInforme('pdf')->getContent())->toContain(textoPdf("INTEGRIDAD COMPROMETIDA en el registro #{$evento->id_bitacora}"))
        ->and(AlertaSeguridad::where('regla', 'bitacora_alterada')->exists())->toBeTrue();
});

it('is only for who may export the log', function (string $rol, int $estado) {
    $this->actingAs(usuarioConRol($rol))
        ->get(route('bitacora.informe', 'pdf'))
        ->assertStatus($estado);
})->with([['Auditor', 200], ['Administrador', 200], ['Gestor', 403], ['Seguridad', 403], ['Turista', 403]]);

// De punta a punta: un ataque, su atención y la entrega de la evidencia.
it('takes an attack from detection to the exported evidence', function () {
    $intruso = '203.0.113.9';

    foreach (range(1, 5) as $intento) {
        $this->withServerVariables(['REMOTE_ADDR' => $intruso])
            ->post(route('login.store'), ['email' => "cuenta{$intento}@example.com", 'password' => 'x']);
    }

    $alerta = AlertaSeguridad::sole();
    expect($alerta->direccion_ip)->toBe($intruso);

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->actingAs($this->auditor);
    $this->patchJson(route('alertas.update', $alerta), ['estado' => 'Resuelta', 'nota' => 'Origen bloqueado.'])->assertOk();

    $filas = filasCsv(descargarInforme('csv', ['ip' => $intruso])->getContent());
    $eventos = array_filter($filas, fn (array $fila): bool => $fila[0] === 'Evento');

    expect($eventos)->toHaveCount(5)
        ->and(array_unique(array_column($eventos, 7)))->toBe([$intruso]);
    $this->postJson(route('bitacora.verificar'))->assertOk()->assertJson(['integra' => true]);

    Auth::logout();
    $this->actingAs(Usuario::factory()->create())->get(route('bitacora.informe', 'csv'))->assertForbidden();
});
