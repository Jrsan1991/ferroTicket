<?php

use App\Actions\Boletos\FirmaBoleto;
use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\ReglaAlerta;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Notifications\AlertaDetectada;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => Notification::fake());

function fallarAcceso(string $correo): void
{
    test()->post(route('login.store'), ['email' => $correo, 'password' => 'clave-equivocada']);
}

/**
 * Un QR de un boleto auténtico al que se le cambió la firma.
 */
function qrAlterado(): string
{
    $viaje = viajeEnVenta();
    $boleto = Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create()->refresh();

    return FirmaBoleto::contenidoQr($boleto).'x';
}

it('detects a brute force attack and tells those who attend alerts at once', function () {
    $admin = Usuario::factory()->administrador()->create();
    $soloMira = Usuario::factory()->conPermisos(['alertas.ver'])->create();

    foreach (range(1, 4) as $intento) {
        fallarAcceso("intruso{$intento}@example.com");
    }
    expect(AlertaSeguridad::count())->toBe(0);

    fallarAcceso('intruso5@example.com');

    $alerta = AlertaSeguridad::sole();
    expect($alerta)
        ->regla->toBe('fuerza_bruta')
        ->severidad->toBe('Alta')
        ->estado->toBe('Nueva')
        ->ocurrencias->toBe(5)
        ->direccion_ip->toBe('127.0.0.1');
    Notification::assertSentTo($admin, AlertaDetectada::class);
    Notification::assertNotSentTo($soloMira, AlertaDetectada::class);

    // Mientras siga abierta, las repeticiones la engrosan sin volver a avisar.
    fallarAcceso('intruso6@example.com');

    expect($alerta->refresh()->ocurrencias)->toBe(6)
        ->and(AlertaSeguridad::count())->toBe(1);
    Notification::assertSentTimes(AlertaDetectada::class, 1);
});

it('opens a new alert once the previous one was resolved', function () {
    foreach (range(1, 5) as $intento) {
        fallarAcceso("intruso{$intento}@example.com");
    }
    AlertaSeguridad::sole()->update(['estado' => AlertaSeguridad::RESUELTA]);

    fallarAcceso('intruso6@example.com');

    expect(AlertaSeguridad::count())->toBe(2);
});

it('raises an alert when an account gets locked', function () {
    config(['auth.bloqueo.intentos' => 2]);
    $usuario = Usuario::factory()->create();

    fallarAcceso($usuario->email);
    fallarAcceso($usuario->email);

    expect(AlertaSeguridad::sole())
        ->regla->toBe('cuenta_bloqueada')
        ->id_usuario->toBe($usuario->id_usuario);
});

it('applies the thresholds configured by who manages alerts', function () {
    $gestor = Usuario::factory()->conPermisos(['alertas.ver', 'alertas.gestionar'])->create();
    $regla = ReglaAlerta::where('clave', 'fuerza_bruta')->sole();

    $this->actingAs($gestor)
        ->putJson(route('alertas.reglas.update', $regla), ['umbral' => 2, 'ventana_minutos' => 5, 'severidad' => 'Crítica', 'activa' => true])
        ->assertOk();
    expect(BitacoraAuditoria::where('entidad', 'ReglaAlerta')->sole()->valores_anteriores['umbral'])->toBe(5);
    Auth::logout();

    fallarAcceso('a@example.com');
    fallarAcceso('b@example.com');

    expect(AlertaSeguridad::sole()->severidad)->toBe('Crítica');
});

it('raises nothing for a rule that was turned off', function () {
    ReglaAlerta::where('clave', 'fuerza_bruta')->update(['activa' => false]);

    foreach (range(1, 6) as $intento) {
        fallarAcceso("intruso{$intento}@example.com");
    }

    expect(AlertaSeguridad::count())->toBe(0);
});

it('raises an alert at the first forged or altered QR read at the platform', function () {
    $admin = Usuario::factory()->administrador()->create();
    $control = Usuario::factory()->conPermisos(['validaciones.registrar'])->create();

    $this->actingAs($control)
        ->postJson(route('validaciones.store'), ['codigo_boleto' => qrAlterado(), 'estacion' => 'Ibarra'])
        ->assertUnprocessable();

    expect(AlertaSeguridad::sole())
        ->regla->toBe('qr_fraudulento')
        ->severidad->toBe('Alta')
        ->id_usuario->toBe($control->id_usuario)
        ->and(BitacoraAuditoria::where('accion', 'QR inválido')->sole()->modulo)->toBe('Abordaje');
    Notification::assertSentTo($admin, AlertaDetectada::class);
});

it('also catches a forged QR that arrives when a scanner synchronizes', function () {
    $control = Usuario::factory()->conPermisos(['validaciones.registrar'])->create();

    $this->actingAs($control)
        ->postJson(route('abordaje.sincronizar'), ['id_dispositivo' => 'anden-1', 'abordajes' => [
            ['id_local' => 'l-1', 'lectura' => qrAlterado(), 'estacion' => 'Ibarra', 'momento' => now()->toIso8601String()],
        ]])
        ->assertOk()
        ->assertJsonPath('resultados.0.resultado', 'rechazado');

    expect(AlertaSeguridad::sole()->regla)->toBe('qr_fraudulento')
        ->and(BitacoraAuditoria::where('accion', 'QR inválido')->sole()->valores_nuevos)->toBe(['dispositivo' => 'anden-1']);
});

it('moves an alert from new to in review to resolved, keeping the answer log', function () {
    $responsable = Usuario::factory()->conPermisos(['alertas.ver', 'alertas.gestionar'])->create();
    $alerta = AlertaSeguridad::factory()->create();
    $this->actingAs($responsable);
    $pasar = fn (string $estado, ?string $nota = null) => $this->patchJson(route('alertas.update', $alerta), ['estado' => $estado, 'nota' => $nota]);

    $pasar('En revisión')->assertOk();
    // Cerrar exige decir qué se hizo.
    $pasar('Resuelta')->assertJsonValidationErrorFor('nota');
    $pasar('Resuelta', 'Dirección bloqueada en el cortafuegos.')->assertOk();
    $pasar('Nueva')->assertJsonValidationErrorFor('estado');

    expect($alerta->refresh())
        ->estado->toBe('Resuelta')
        ->resuelta_por->toBe($responsable->id_usuario)
        ->resuelta_en->not->toBeNull()
        ->and($alerta->seguimientos->pluck('estado_nuevo')->all())->toBe(['En revisión', 'Resuelta'])
        ->and($alerta->seguimientos[1]->nota)->toBe('Dirección bloqueada en el cortafuegos.')
        ->and(BitacoraAuditoria::where('entidad', 'AlertaSeguridad')->count())->toBe(2);
});

it('shows the panel, the evidence and the pending counter to who may see alerts', function () {
    foreach (range(1, 5) as $intento) {
        fallarAcceso("intruso{$intento}@example.com");
    }
    $alerta = AlertaSeguridad::sole();
    $auditor = usuarioConRol('Auditor');

    $this->actingAs($auditor)
        ->get(route('alertas.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('seguridad/Alertas')
            ->has('alertas.data', 1)
            ->has('reglas', 6)
            ->where('puedeConfigurar', true)
            ->where('alertasNuevas', 1));

    $this->get(route('alertas.show', $alerta))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('seguridad/Alerta')
            ->where('siguientes', ['En revisión', 'Resuelta'])
            ->where('puedeAtender', true)
            ->has('evidencias', 5));
});

it('keeps alerts away from who lacks the permission', function () {
    $alerta = AlertaSeguridad::factory()->create();
    $regla = ReglaAlerta::first();

    $this->actingAs(Usuario::factory()->create());
    $this->getJson(route('alertas.index'))->assertForbidden();
    $this->getJson(route('alertas.show', $alerta))->assertForbidden();

    $this->actingAs(Usuario::factory()->conPermisos(['alertas.ver'])->create());
    $this->patchJson(route('alertas.update', $alerta), ['estado' => 'En revisión'])->assertForbidden();
    $this->putJson(route('alertas.reglas.update', $regla), [])->assertForbidden();
});
