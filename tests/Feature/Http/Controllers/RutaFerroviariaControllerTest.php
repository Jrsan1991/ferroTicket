<?php

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the routes', function () {
    $this->getJson(route('rutas.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the routes for any authenticated user', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('rutas.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_ruta', $ruta->id_ruta);
    });
});

describe('show', function () {
    it('shows the route with its attractions', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('rutas.show', $atractivo->ruta))
            ->assertOk()
            ->assertJsonPath('id_ruta', $atractivo->id_ruta)
            ->assertJsonPath('atractivos.0.id_atractivo', $atractivo->id_atractivo);
    });
});

describe('store', function () {
    it('creates a route', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), [
                'codigo_ruta' => 'RT-001',
                'nombre' => 'Trujillo - Huanchaco',
                'estacion_origen' => 'Trujillo',
                'estacion_destino' => 'Huanchaco',
                'distancia_km' => 14.5,
            ])
            ->assertCreated()
            ->assertJsonPath('codigo_ruta', 'RT-001');

        expect(RutaFerroviaria::where('codigo_ruta', 'RT-001')->sole())
            ->nombre->toBe('Trujillo - Huanchaco')
            ->estado_ruta->toBe('Activa');
    });

    it('returns 403 without the rutas.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('rutas.store'), ['codigo_ruta' => 'RT-001'])
            ->assertForbidden();

        $this->assertDatabaseMissing('rutas_ferroviarias', ['codigo_ruta' => 'RT-001']);
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_ruta', 'nombre', 'estacion_origen', 'estacion_destino', 'distancia_km']);
    });

    it('returns 422 when the code is already taken', function () {
        RutaFerroviaria::factory()->create(['codigo_ruta' => 'RT-001']);

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), ['codigo_ruta' => 'RT-001'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_ruta' => 'El valor de código de ruta ya está registrado.']);
    });

    it('returns 422 when origin and destination are the same station', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), ['estacion_origen' => 'Trujillo', 'estacion_destino' => 'Trujillo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estacion_destino' => 'Los campos estación de destino y estación de origen deben ser diferentes.']);
    });
});

describe('update', function () {
    it('updates the route', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['estado_ruta' => 'Inactiva'])
            ->assertOk()
            ->assertJsonPath('estado_ruta', 'Inactiva');

        expect($ruta->fresh()->estado_ruta)->toBe('Inactiva');
    });

    it('allows keeping the route its own code', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['codigo_ruta' => $ruta->codigo_ruta])
            ->assertOk();
    });

    it('returns 403 without the rutas.editar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('rutas.update', $ruta), ['estado_ruta' => 'Inactiva'])
            ->assertForbidden();

        expect($ruta->fresh()->estado_ruta)->toBe('Activa');
    });
});

describe('destroy', function () {
    it('deletes a route without trips or attractions', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $ruta))
            ->assertOk();

        $this->assertModelMissing($ruta);
    });

    it('returns 409 when the route has tourist attractions', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $atractivo->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene atractivos turísticos asociados');

        $this->assertModelExists($atractivo);
    });

    it('returns 409 when the route has trips', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $viaje->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene viajes asignados');

        $this->assertModelExists($viaje->ruta);
    });

    it('returns 409 when the route has fares', function () {
        $tarifa = Tarifa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $tarifa->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene tarifas asociadas');

        $this->assertModelExists($tarifa->ruta);
    });

    it('returns 403 without the rutas.eliminar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('rutas.destroy', $ruta))
            ->assertForbidden();

        $this->assertModelExists($ruta);
    });
});

describe('inertia views', function () {
    it('renders rutas/Index with permissions of the user', function () {
        $ruta = RutaFerroviaria::factory()->create();
        Viaje::factory()->for($ruta, 'ruta')->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->get(route('rutas.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('rutas/Index')
                ->where('rutas.0.viajes_count', 1)
                ->where('permisos.crear', true)
                ->where('permisos.editar', false));
    });

    it('renders rutas/Show with attractions and upcoming trips', function () {
        $ruta = RutaFerroviaria::factory()->create();
        AtractivoTuristico::factory()->for($ruta, 'ruta')->create();

        $this->actingAs(Usuario::factory()->create())
            ->get(route('rutas.show', $ruta))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('rutas/Show')
                ->where('ruta.id_ruta', $ruta->id_ruta)
                ->has('ruta.atractivos', 1));
    });

    it('redirects back after creating and updating via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();
        $datos = [
            'codigo_ruta' => 'R-01',
            'nombre' => 'Ruta uno',
            'estacion_origen' => 'Quito',
            'estacion_destino' => 'Ibarra',
            'distancia_km' => 120,
        ];

        $this->actingAs($admin)->from(route('rutas.index'))
            ->post(route('rutas.store'), $datos)
            ->assertRedirect(route('rutas.index'));

        $ruta = RutaFerroviaria::where('codigo_ruta', 'R-01')->sole();

        $this->actingAs($admin)->from(route('rutas.index'))
            ->put(route('rutas.update', $ruta), ['nombre' => 'Ruta dos'])
            ->assertRedirect(route('rutas.index'));

        expect($ruta->fresh()->nombre)->toBe('Ruta dos');
    });

    it('keeps the route and redirects back when deleting one with trips via browser form', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->from(route('rutas.index'))
            ->delete(route('rutas.destroy', $viaje->ruta))
            ->assertRedirect(route('rutas.index'));

        $this->assertModelExists($viaje->ruta);
    });

    it('redirects to rutas.index after deleting via browser form', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->delete(route('rutas.destroy', $ruta))
            ->assertRedirect(route('rutas.index'));

        $this->assertModelMissing($ruta);
    });
});
