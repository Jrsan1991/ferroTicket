<?php

use App\Models\IncidenciaOperativa;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the incidents', function () {
    $this->getJson(route('incidencias.index'))->assertUnauthorized();
});

describe('index', function () {
    it('returns 403 without the incidencias.ver permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('incidencias.index'))
            ->assertForbidden();
    });
});

describe('store', function () {
    it('reports an open incident on behalf of the authenticated user', function () {
        $viaje = Viaje::factory()->create();
        $usuario = Usuario::factory()->conPermisos(['incidencias.crear'])->create();

        $this->actingAs($usuario)
            ->postJson(route('incidencias.store'), [
                'id_viaje' => $viaje->id_viaje,
                'tipo_incidencia' => 'Mecanica',
                'descripcion' => 'Falla en los frenos del vagon 2',
                'nivel_gravedad' => 'Alta',
            ])
            ->assertCreated()
            ->assertJsonPath('estado_incidencia', 'Abierta')
            ->assertJsonPath('id_usuario', $usuario->id_usuario);

        expect($viaje->incidencias()->sole()->nivel_gravedad)->toBe('Alta');
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.crear'])->create())
            ->postJson(route('incidencias.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tipo_incidencia', 'descripcion']);
    });

    it('returns 403 without the incidencias.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('incidencias.store'), [])
            ->assertForbidden();
    });
});

describe('update', function () {
    it('stamps the resolution time when the incident is resolved', function () {
        $incidencia = IncidenciaOperativa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.editar'])->create())
            ->patchJson(route('incidencias.update', $incidencia), ['estado_incidencia' => 'Resuelta'])
            ->assertOk();

        expect($incidencia->fresh()->fecha_resolucion)->not->toBeNull();
    });

    it('clears the resolution time when the incident is reopened', function () {
        $incidencia = IncidenciaOperativa::factory()->resuelta()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.editar'])->create())
            ->patchJson(route('incidencias.update', $incidencia), ['estado_incidencia' => 'Abierta'])
            ->assertOk();

        expect($incidencia->fresh()->fecha_resolucion)->toBeNull();
    });
});

describe('destroy', function () {
    it('deletes the incident', function () {
        $incidencia = IncidenciaOperativa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.eliminar'])->create())
            ->deleteJson(route('incidencias.destroy', $incidencia))
            ->assertOk();

        $this->assertModelMissing($incidencia);
    });
});

describe('inertia views', function () {
    it('renders incidencias/Index with options and permissions', function () {
        IncidenciaOperativa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.ver', 'incidencias.crear'])->create())
            ->get(route('incidencias.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('incidencias/Index')
                ->has('incidencias', 1)
                ->has('viajes', 1)
                ->where('gravedades', ['Baja', 'Media', 'Alta', 'Critica'])
                ->where('permisos.crear', true)
                ->where('permisos.editar', false));
    });

    it('returns 403 for the browser page without incidencias.ver', function () {
        $this->actingAs(Usuario::factory()->create())
            ->get(route('incidencias.index'))
            ->assertForbidden();
    });

    it('renders incidencias/Show', function () {
        $incidencia = IncidenciaOperativa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['incidencias.ver'])->create())
            ->get(route('incidencias.show', $incidencia))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('incidencias/Show')
                ->where('incidencia.id_incidencia', $incidencia->id_incidencia));
    });

    it('reports, resolves and deletes via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();

        $this->actingAs($admin)->from(route('incidencias.index'))
            ->post(route('incidencias.store'), [
                'tipo_incidencia' => 'Clima',
                'descripcion' => 'Lluvia intensa en el tramo.',
                'id_viaje' => null,
            ])
            ->assertRedirect(route('incidencias.index'));

        $incidencia = IncidenciaOperativa::sole();

        $this->actingAs($admin)->from(route('incidencias.index'))
            ->put(route('incidencias.update', $incidencia), ['estado_incidencia' => 'Resuelta'])
            ->assertRedirect(route('incidencias.index'));

        expect($incidencia->fresh())
            ->estado_incidencia->toBe('Resuelta')
            ->fecha_resolucion->not->toBeNull();

        $this->actingAs($admin)
            ->delete(route('incidencias.destroy', $incidencia))
            ->assertRedirect(route('incidencias.index'));

        $this->assertModelMissing($incidencia);
    });
});
