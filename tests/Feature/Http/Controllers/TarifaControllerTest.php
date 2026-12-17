<?php

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;

it('returns 401 when a guest requests the fares', function () {
    $this->getJson(route('tarifas.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the fares to any authenticated user', function () {
        Tarifa::factory()->count(2)->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('tarifas.index'))
            ->assertOk()
            ->assertJsonCount(2);
    });
});

describe('store', function () {
    it('creates a fare and records it in the audit log', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.crear'])->create())
            ->postJson(route('tarifas.store'), [
                'id_ruta' => $ruta->id_ruta,
                'tipo_pasajero' => 'Tercera edad',
                'precio' => 7.5,
                'fecha_inicio_vigencia' => now()->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('precio', '7.50')
            ->assertJsonPath('activa', true);

        $tarifa = $ruta->tarifas()->sole();

        $this->assertDatabaseHas(BitacoraAuditoria::class, ['accion' => 'Crear', 'entidad' => 'Tarifa', 'id_entidad' => $tarifa->id_tarifa]);
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.crear'])->create())
            ->postJson(route('tarifas.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta', 'tipo_pasajero', 'precio', 'fecha_inicio_vigencia']);
    });

    it('returns 422 when the passenger type is unknown', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.crear'])->create())
            ->postJson(route('tarifas.store'), ['tipo_pasajero' => 'Mascota'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_pasajero' => 'The selected tipo pasajero is invalid.']);
    });

    it('returns 403 without the tarifas.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('tarifas.store'), [])
            ->assertForbidden();
    });
});

describe('update', function () {
    it('updates the fare', function () {
        $tarifa = Tarifa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.editar'])->create())
            ->patchJson(route('tarifas.update', $tarifa), ['activa' => false])
            ->assertOk()
            ->assertJsonPath('activa', false);

        expect($tarifa->fresh()->activa)->toBeFalse();
    });

    it('returns 422 when the end date would precede the stored start date', function () {
        $tarifa = Tarifa::factory()->create(['fecha_inicio_vigencia' => now()->toDateString()]);

        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.editar'])->create())
            ->patchJson(route('tarifas.update', $tarifa), ['fecha_fin_vigencia' => now()->subDay()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_fin_vigencia' => 'La fecha de fin de vigencia debe ser igual o posterior a la de inicio.']);
    });
});

describe('destroy', function () {
    it('deletes a fare without tickets', function () {
        $tarifa = Tarifa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.eliminar'])->create())
            ->deleteJson(route('tarifas.destroy', $tarifa))
            ->assertOk();

        $this->assertModelMissing($tarifa);
    });

    it('returns 409 when the fare has sold tickets', function () {
        $tarifa = Boleto::factory()->create()->tarifa;

        $this->actingAs(Usuario::factory()->conPermisos(['tarifas.eliminar'])->create())
            ->deleteJson(route('tarifas.destroy', $tarifa))
            ->assertConflict();

        $this->assertModelExists($tarifa);
    });
});
