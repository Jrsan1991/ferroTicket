<?php

use App\Models\BitacoraAuditoria;
use App\Models\ReglaDescuento;
use App\Models\Usuario;

beforeEach(function () {
    $this->travelTo('2026-12-31 12:00:00');
});

it('returns 401 when a guest requests the discounts', function () {
    $this->getJson(route('reglas-descuento.index'))->assertUnauthorized();
});

it('registers a discount with its requirement and audits it', function () {
    $this->actingAs(Usuario::factory()->conPermisos(['tarifas.crear'])->create())
        ->postJson(route('reglas-descuento.store'), [
            'tipo_pasajero' => 'Discapacidad',
            'porcentaje' => 50,
            'requisito' => 'Carné de discapacidad',
            'fecha_inicio_vigencia' => '2027-01-01',
        ])
        ->assertCreated()
        ->assertJsonPath('porcentaje', '50.00');

    expect(BitacoraAuditoria::where('entidad', 'ReglaDescuento')->count())->toBe(1);
});

it('returns 422 for invalid rules', function (array $cambios, string $campo) {
    $this->actingAs(Usuario::factory()->conPermisos(['tarifas.crear'])->create())
        ->postJson(route('reglas-descuento.store'), [
            'tipo_pasajero' => 'Nino',
            'porcentaje' => 50,
            'fecha_inicio_vigencia' => '2027-01-01',
            ...$cambios,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);

    expect(ReglaDescuento::count())->toBe(0);
})->with([
    'the base category' => [['tipo_pasajero' => 'Adulto'], 'tipo_pasajero'],
    'more than the whole price' => [['porcentaje' => 100.01], 'porcentaje'],
    'three decimals' => [['porcentaje' => '33.333'], 'porcentaje'],
    'an end before the start' => [['fecha_fin_vigencia' => '2026-12-31'], 'fecha_fin_vigencia'],
]);

it('returns 403 without the tarifas permissions', function () {
    $usuario = Usuario::factory()->create();
    $regla = ReglaDescuento::factory()->create();

    $this->actingAs($usuario)->postJson(route('reglas-descuento.store'), [])->assertForbidden();
    $this->actingAs($usuario)->patchJson(route('reglas-descuento.update', $regla), ['porcentaje' => 10])->assertForbidden();

    expect($regla->fresh()->porcentaje)->toBe('50.00');
});

it('keeps the old percentage as history when a rule in force changes', function () {
    $regla = ReglaDescuento::factory()->create(['fecha_inicio_vigencia' => '2026-01-01']);

    $this->actingAs(Usuario::factory()->conPermisos(['tarifas.editar'])->create())
        ->patchJson(route('reglas-descuento.update', $regla), ['porcentaje' => 60])
        ->assertOk()
        ->assertJsonPath('porcentaje', '60.00');

    expect($regla->fresh())
        ->porcentaje->toBe('50.00')
        ->fecha_fin_vigencia->toDateString()->toBe('2026-12-30')
        ->and(ReglaDescuento::vigentePara('Nino', now())->porcentaje)->toBe('60.00');
});

it('changes the requirement in place', function () {
    $regla = ReglaDescuento::factory()->create();

    $this->actingAs(Usuario::factory()->conPermisos(['tarifas.editar'])->create())
        ->patchJson(route('reglas-descuento.update', $regla), ['requisito' => 'Partida de nacimiento'])
        ->assertOk();

    expect($regla->fresh()->requisito)->toBe('Partida de nacimiento')
        ->and(ReglaDescuento::count())->toBe(1);
});
