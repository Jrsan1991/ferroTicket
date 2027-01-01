<?php

use App\Actions\Auditoria\SelloBitacora;
use App\Actions\Auditoria\VerificarCadena;
use App\Exceptions\BitacoraInmutableException;
use App\Models\AlertaSeguridad;
use App\Models\BitacoraAuditoria;
use App\Models\Estacion;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(fn () => Notification::fake());

/**
 * Tres registros seguidos.
 *
 * @return list<BitacoraAuditoria>
 */
function tresRegistros(): array
{
    return array_map(
        fn (string $accion): BitacoraAuditoria => BitacoraAuditoria::registrarEvento($accion, 'Reporte', ['paso' => $accion]),
        ['Uno', 'Dos', 'Tres'],
    );
}

it('chains every record to the previous one with a SHA-256 seal', function () {
    tresRegistros();

    $registros = BitacoraAuditoria::orderBy('id_bitacora')->get();

    expect($registros[0]->hash_anterior)->toBe(SelloBitacora::ORIGEN)
        ->and($registros[1]->hash_anterior)->toBe($registros[0]->hash)
        ->and($registros[2]->hash_anterior)->toBe($registros[1]->hash)
        ->and($registros[2]->hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($registros[0]->modulo)->toBe('Reportes')
        ->and(app(VerificarCadena::class)())->toMatchArray(['integra' => true, 'revisados' => 3, 'falla' => null]);
});

it('has the database refuse to change, delete or replace a record', function (string $operacion) {
    $registro = BitacoraAuditoria::registrarEvento('Crear', 'Usuario', ['a' => 1]);
    $fila = DB::table('bitacora_auditoria')->where('id_bitacora', $registro->id_bitacora);

    expect(fn () => match ($operacion) {
        'update' => $fila->update(['accion' => 'Otra']),
        'delete' => $fila->delete(),
        'replace' => DB::insert(
            'INSERT OR REPLACE INTO bitacora_auditoria (id_bitacora, accion, entidad, created_at, updated_at) VALUES (?, ?, ?, ?, ?)',
            [$registro->id_bitacora, 'Otra', 'Usuario', now(), now()],
        ),
    })->toThrow(QueryException::class, 'inmutable');

    expect(DB::table('bitacora_auditoria')->pluck('accion')->all())->toBe(['Crear']);
})->with(['update', 'delete', 'replace']);

it('raises a critical alert when a write the database refused is reported', function () {
    BitacoraAuditoria::registrarEvento('Crear', 'Usuario', []);

    try {
        DB::table('bitacora_auditoria')->delete();
    } catch (QueryException $excepcion) {
        report($excepcion);
    }

    expect(AlertaSeguridad::where('regla', 'bitacora_alterada')->sole()->severidad)->toBe('Crítica');
});

it('refuses changes through the model', function () {
    $registro = BitacoraAuditoria::registrarEvento('Crear', 'Usuario', []);

    expect(fn () => $registro->update(['accion' => 'Otra']))->toThrow(BitacoraInmutableException::class)
        ->and(fn () => $registro->delete())->toThrow(BitacoraInmutableException::class)
        ->and($registro->fresh()->accion)->toBe('Crear');
});

it('denies editing or deleting through the API, records the attempt and raises an alert', function (string $metodo) {
    $registro = BitacoraAuditoria::registrarEvento('Crear', 'Usuario', []);
    $admin = Usuario::factory()->administrador()->create();

    $this->actingAs($admin)->{$metodo}(route('bitacora.inmutable', $registro))->assertForbidden();

    expect($registro->fresh())->not->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'Intento de alteración')->sole())
        ->id_entidad->toBe($registro->id_bitacora)
        ->id_usuario->toBe($admin->id_usuario)
        ->and(BitacoraAuditoria::where('accion', 'Acceso denegado')->exists())->toBeFalse()
        ->and(AlertaSeguridad::sole()->regla)->toBe('bitacora_alterada');
})->with(['putJson', 'patchJson', 'deleteJson']);

it('detects a record altered behind the back of the triggers', function () {
    [, $segundo] = tresRegistros();
    DB::unprepared('DROP TRIGGER bitacora_sin_cambios');
    DB::table('bitacora_auditoria')->where('id_bitacora', $segundo->id_bitacora)->update(['valores_nuevos' => '{"paso":"otro"}']);

    expect(app(VerificarCadena::class)()['falla']['id_bitacora'])->toBe($segundo->id_bitacora);

    $this->actingAs(usuarioConRol('Auditor'))
        ->get(route('bitacora.show', $segundo->id_bitacora))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('bitacora/Show')->where('integro', false));

    expect(Artisan::call('auditoria:verificar'))->toBe(1)
        ->and(AlertaSeguridad::where('regla', 'bitacora_alterada')->exists())->toBeTrue();
});

it('detects a record removed from the middle of the chain', function () {
    [, $segundo, $tercero] = tresRegistros();
    DB::unprepared('DROP TRIGGER bitacora_sin_borrado');
    DB::table('bitacora_auditoria')->where('id_bitacora', $segundo->id_bitacora)->delete();

    expect(app(VerificarCadena::class)()['falla']['id_bitacora'])->toBe($tercero->id_bitacora);
});

it('records any change the operation did not record itself, without keeping what was sent', function () {
    $admin = Usuario::factory()->administrador()->create();

    $this->actingAs($admin)
        ->postJson(route('estaciones.store'), ['nombre' => 'Parada de prueba', 'referencia' => 'Kilómetro siete'])
        ->assertCreated();

    $registro = BitacoraAuditoria::sole();

    expect($registro)
        ->accion->toBe('Crear')
        ->entidad->toBe('Estacion')
        ->modulo->toBe('Operación')
        ->id_usuario->toBe($admin->id_usuario)
        ->and($registro->valores_nuevos)->toBe(['ruta' => 'estaciones.store', 'metodo' => 'POST', 'estado' => 201, 'campos' => ['nombre', 'referencia']])
        ->and($registro->getRawOriginal('valores_nuevos'))->not->toContain('siete');

    $estacion = Estacion::where('nombre', 'Parada de prueba')->sole();
    $this->actingAs($admin)->deleteJson(route('estaciones.destroy', $estacion))->assertSuccessful();

    expect(BitacoraAuditoria::latest('id_bitacora')->first())
        ->accion->toBe('Eliminar')
        ->id_entidad->toBe($estacion->getKey());
});

it('does not record a request that changed nothing', function () {
    $this->actingAs(Usuario::factory()->administrador()->create())
        ->postJson(route('estaciones.store'), [])
        ->assertUnprocessable();
    $this->getJson(route('estaciones.index'))->assertOk();

    expect(BitacoraAuditoria::count())->toBe(0);
});

it('records every refusal for lack of permission and raises an alert when they pile up', function () {
    $usuario = Usuario::factory()->create();

    foreach (range(1, 10) as $intento) {
        $this->actingAs($usuario)->getJson(route('usuarios.index'))->assertForbidden();
    }

    expect(BitacoraAuditoria::where('accion', 'Acceso denegado')->where('id_usuario', $usuario->id_usuario)->count())->toBe(10)
        ->and(AlertaSeguridad::sole())
        ->regla->toBe('acceso_denegado')
        ->id_usuario->toBe($usuario->id_usuario);
});

it('records logins, failed logins and logouts', function () {
    $usuario = Usuario::factory()->create();

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'clave-equivocada']);
    $this->post(route('login.store'), ['email' => 'nadie@example.com', 'password' => 'clave-equivocada']);
    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);
    $this->post(route('logout'));

    $registros = BitacoraAuditoria::orderBy('id_bitacora')->get();

    expect($registros->pluck('accion')->all())->toBe(['Acceso fallido', 'Acceso fallido', 'Inicio de sesión', 'Cierre de sesión'])
        ->and($registros->pluck('modulo')->unique()->all())->toBe(['Acceso'])
        ->and($registros[0]->id_usuario)->toBe($usuario->id_usuario)
        ->and($registros[1]->id_usuario)->toBeNull()
        ->and($registros[1]->valores_nuevos['correo'])->toBe('n****@example.com')
        ->and($registros->toJson())->not->toContain('clave-equivocada');
});

it('filters the log by module, user, entity, action and Ecuador days, a page at a time', function () {
    $auditor = usuarioConRol('Auditor');
    $this->travelTo(CarbonImmutable::parse('2027-03-09 23:30', 'America/Guayaquil'));
    BitacoraAuditoria::registrarEvento('Exportar', 'Reporte', []);
    $this->travelTo(CarbonImmutable::parse('2027-03-10 00:30', 'America/Guayaquil'));
    BitacoraAuditoria::registrarEvento('Crear', 'Viaje', [], 7, $auditor->id_usuario);

    $acciones = fn (array $filtros): array => $this->actingAs($auditor)
        ->getJson(route('bitacora.index', $filtros))
        ->assertOk()
        ->json('data.*.accion');

    expect($acciones([]))->toBe(['Crear', 'Exportar'])
        ->and($acciones(['orden' => 'asc']))->toBe(['Exportar', 'Crear'])
        ->and($acciones(['desde' => '2027-03-10', 'hasta' => '2027-03-10']))->toBe(['Crear'])
        ->and($acciones(['hasta' => '2027-03-09']))->toBe(['Exportar'])
        ->and($acciones(['modulo' => 'Reportes']))->toBe(['Exportar'])
        ->and($acciones(['id_usuario' => $auditor->id_usuario, 'entidad' => 'Viaje', 'id_entidad' => 7, 'accion' => 'Crear']))->toBe(['Crear']);

    $this->getJson(route('bitacora.index', ['por_pagina' => 1]))
        ->assertOk()
        ->assertJsonPath('total', 2)
        ->assertJsonPath('last_page', 2);
});

it('keeps the forensic API closed to everyone but the auditor and the administrator', function (string $rol, int $estado) {
    $usuario = usuarioConRol($rol);
    $registro = BitacoraAuditoria::registrarEvento('Crear', 'Viaje', []);

    $this->actingAs($usuario)->getJson(route('bitacora.index'))->assertStatus($estado);
    $this->actingAs($usuario)->getJson(route('bitacora.show', $registro))->assertStatus($estado);
    $this->actingAs($usuario)->postJson(route('bitacora.verificar'))->assertStatus($estado);
})->with([
    ['Auditor', 200], ['Administrador', 200], ['Operador', 403], ['Seguridad', 403], ['Boleteria', 403],
    ['Control', 403], ['Gestor', 403], ['Financiero', 403], ['Turista', 403], ['Agencia', 403],
]);

it('verifies the whole chain on demand and records that it was done', function () {
    BitacoraAuditoria::registrarEvento('Crear', 'Viaje', []);

    $this->actingAs(usuarioConRol('Auditor'))
        ->postJson(route('bitacora.verificar'))
        ->assertOk()
        ->assertJson(['integra' => true, 'revisados' => 1]);

    expect(BitacoraAuditoria::latest('id_bitacora')->value('accion'))->toBe('Verificar integridad');
});
