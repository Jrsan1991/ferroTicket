<?php

use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the stations', function () {
    $this->getJson(route('estaciones.index'))->assertUnauthorized();
});

describe('index', function () {
    it('shows the stations and the routes using them to route managers', function () {
        RutaFerroviaria::factory()->conParadas('Ibarra', 'Salinas')->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->get(route('estaciones.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('estaciones/Index')
                ->has('estaciones', 2)
                ->where('estaciones.0.rutas_count', 1)
                ->where('permisos.editar', true)
                ->where('permisos.crear', false));
    });

    it('returns 403 to users who do not manage routes', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('estaciones.index'))
            ->assertForbidden();
    });
});

describe('store', function () {
    it('creates a station with a tidy name', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('estaciones.store'), ['nombre' => '  Andrade   Marín ', 'referencia' => 'Parque central'])
            ->assertCreated()
            ->assertJsonPath('nombre', 'Andrade Marín')
            ->assertJsonPath('estado', 'Activa');
    });

    it('returns 422 when the name already exists with other capitals', function () {
        Estacion::factory()->create(['nombre' => 'Ándes']);

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('estaciones.store'), ['nombre' => 'ándes'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Ya existe una estación con ese nombre.']);
    });

    it('returns 403 without the rutas.crear permission', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->postJson(route('estaciones.store'), ['nombre' => 'Salinas'])
            ->assertForbidden();

        expect(Estacion::count())->toBe(0);
    });
});

describe('update', function () {
    it('renames the ends of the routes that use the station', function () {
        $ruta = RutaFerroviaria::factory()->conParadas('Ibarra', 'Salinas')->create();
        $salinas = Estacion::buscarPorNombre('Salinas');

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('estaciones.update', $salinas), ['nombre' => 'Salinas de Ibarra'])
            ->assertOk();

        expect($ruta->fresh()->estacion_destino)->toBe('Salinas de Ibarra');
    });

    it('refuses to deactivate a station of an active route', function () {
        RutaFerroviaria::factory()->conParadas('Ibarra', 'Salinas')->create();
        $ibarra = Estacion::buscarPorNombre('Ibarra');

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('estaciones.update', $ibarra), ['estado' => 'Inactiva'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estado' => 'No se puede desactivar la estación porque forma parte de rutas activas.']);

        expect($ibarra->fresh()->estado)->toBe('Activa');
    });
});

describe('destroy', function () {
    it('deletes a station that no route uses', function () {
        $estacion = Estacion::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('estaciones.destroy', $estacion))
            ->assertOk();

        $this->assertModelMissing($estacion);
    });

    it('returns 409 when a route stops at the station', function () {
        RutaFerroviaria::factory()->conParadas('Ibarra', 'Salinas')->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('estaciones.destroy', Estacion::buscarPorNombre('Ibarra')))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La estación es parada de una o más rutas');

        expect(Estacion::count())->toBe(2);
    });
});
