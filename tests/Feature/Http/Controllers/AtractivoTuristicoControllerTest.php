<?php

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;

it('returns 401 when a guest requests the attractions', function () {
    $this->getJson(route('atractivos.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the attractions with their route', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('atractivos.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_atractivo', $atractivo->id_atractivo)
            ->assertJsonPath('0.ruta.id_ruta', $atractivo->id_ruta);
    });
});

describe('show', function () {
    it('shows the attraction', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('atractivos.show', $atractivo))
            ->assertOk()
            ->assertJsonPath('id_atractivo', $atractivo->id_atractivo);
    });
});

describe('store', function () {
    it('creates an attraction', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre' => 'Chan Chan',
                'tipo_atractivo' => 'Histórico',
            ])
            ->assertCreated()
            ->assertJsonPath('nombre', 'Chan Chan');

        expect($ruta->atractivos()->sole())
            ->tipo_atractivo->toBe('Histórico')
            ->estado->toBe('Activo');
    });

    it('returns 403 without the atractivos.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('atractivos.store'), [])
            ->assertForbidden();
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta', 'nombre']);
    });

    it('returns 422 when the route does not exist', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), ['id_ruta' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta' => 'The selected id ruta is invalid.']);
    });
});

describe('update', function () {
    it('updates the attraction', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Inactivo'])
            ->assertOk()
            ->assertJsonPath('estado', 'Inactivo');

        expect($atractivo->fresh()->estado)->toBe('Inactivo');
    });

    it('returns 403 without the atractivos.editar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Inactivo'])
            ->assertForbidden();

        expect($atractivo->fresh()->estado)->toBe('Activo');
    });
});

describe('destroy', function () {
    it('deletes the attraction', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.eliminar'])->create())
            ->deleteJson(route('atractivos.destroy', $atractivo))
            ->assertOk();

        $this->assertModelMissing($atractivo);
    });

    it('returns 403 without the atractivos.eliminar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('atractivos.destroy', $atractivo))
            ->assertForbidden();

        $this->assertModelExists($atractivo);
    });
});
