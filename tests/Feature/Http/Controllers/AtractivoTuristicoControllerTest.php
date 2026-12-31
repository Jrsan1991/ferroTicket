<?php

use App\Models\AtractivoTuristico;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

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
                'nombre_emprendimiento' => 'Dulces de Salinas',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Dulces artesanales de la comunidad.',
            ])
            ->assertCreated()
            ->assertJsonPath('nombre_emprendimiento', 'Dulces de Salinas')
            ->assertJsonPath('acreditado_oficial', false);

        expect($ruta->atractivos()->sole())
            ->categoria->toBe('Gastronomía')
            ->acreditado_oficial->toBeFalse();
    });

    it('creates an accredited attraction with the atractivos.acreditar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear', 'atractivos.acreditar'])->create())
            ->postJson(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre_emprendimiento' => 'Dulces de Salinas',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Dulces artesanales de la comunidad.',
                'acreditado_oficial' => true,
            ])
            ->assertCreated();

        expect($ruta->atractivos()->sole()->acreditado_oficial)->toBeTrue();
    });

    it('returns 403 when creating an accredited attraction without the atractivos.acreditar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre_emprendimiento' => 'Dulces de Salinas',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Dulces artesanales de la comunidad.',
                'acreditado_oficial' => true,
            ])
            ->assertForbidden();

        expect($ruta->atractivos()->exists())->toBeFalse();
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
            ->assertJsonValidationErrors(['id_ruta', 'nombre_emprendimiento', 'categoria', 'descripcion']);
    });

    it('returns 422 when the route does not exist', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), ['id_ruta' => 999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta' => 'El valor seleccionado en ruta no es válido.']);
    });
});

describe('update', function () {
    it('updates the attraction', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['categoria' => 'Artesanía'])
            ->assertOk()
            ->assertJsonPath('categoria', 'Artesanía');

        expect($atractivo->fresh()->categoria)->toBe('Artesanía');
    });

    it('accepts an unchanged accreditation without the atractivos.acreditar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['acreditado_oficial' => false, 'categoria' => 'Artesanía'])
            ->assertOk();
    });

    it('grants and revokes the accreditation with the atractivos.acreditar permission', function (bool $actual, bool $nuevo) {
        $atractivo = AtractivoTuristico::factory()->create(['acreditado_oficial' => $actual]);

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar', 'atractivos.acreditar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['acreditado_oficial' => $nuevo])
            ->assertOk()
            ->assertJsonPath('acreditado_oficial', $nuevo);

        expect($atractivo->fresh()->acreditado_oficial)->toBe($nuevo);
    })->with([
        'grant' => [false, true],
        'revoke' => [true, false],
    ]);

    it('returns 403 when changing the accreditation without the atractivos.acreditar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['acreditado_oficial' => true])
            ->assertForbidden();

        expect($atractivo->fresh()->acreditado_oficial)->toBeFalse();
    });

    it('returns 403 without the atractivos.editar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create(['categoria' => 'Naturaleza']);

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('atractivos.update', $atractivo), ['categoria' => 'Artesanía'])
            ->assertForbidden();

        expect($atractivo->fresh()->categoria)->toBe('Naturaleza');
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

describe('inertia views', function () {
    it('renders atractivos/Index with the permissions of the user', function () {
        AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear', 'atractivos.acreditar'])->create())
            ->get(route('atractivos.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('atractivos/Index')
                ->has('atractivos', 1)
                ->has('rutas', 1)
                ->where('permisos.crear', true)
                ->where('permisos.editar', false)
                ->where('permisos.acreditar', true));
    });

    it('renders atractivos/Show with its route', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->get(route('atractivos.show', $atractivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('atractivos/Show')
                ->where('atractivo.id_atractivo', $atractivo->id_atractivo)
                ->where('atractivo.ruta.id_ruta', $atractivo->id_ruta));
    });

    it('redirects back after creating and updating via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs($admin)->from(route('atractivos.index'))
            ->post(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre_emprendimiento' => 'Café del tren',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Café artesanal.',
            ])
            ->assertRedirect(route('atractivos.index'));

        $atractivo = AtractivoTuristico::where('nombre_emprendimiento', 'Café del tren')->sole();

        $this->actingAs($admin)->from(route('atractivos.index'))
            ->put(route('atractivos.update', $atractivo), ['categoria' => 'Bebidas'])
            ->assertRedirect(route('atractivos.index'));

        expect($atractivo->fresh()->categoria)->toBe('Bebidas');
    });

    it('redirects to atractivos.index after deleting via browser form', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->delete(route('atractivos.destroy', $atractivo))
            ->assertRedirect(route('atractivos.index'));

        $this->assertModelMissing($atractivo);
    });
});

describe('responsable', function () {
    it('offers the users as possible owners only to those who manage attractions', function () {
        $responsable = Usuario::factory()->create();
        AtractivoTuristico::factory()->create(['id_usuario' => $responsable->id_usuario]);

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->get(route('atractivos.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('usuarios', 2)
                ->where('atractivos.0.usuario.id_usuario', $responsable->id_usuario)
                ->missing('usuarios.0.email'));

        $this->actingAs(Usuario::factory()->create())
            ->get(route('atractivos.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('usuarios', 0)
                ->missing('atractivos.0.usuario'));
    });

    it('assigns and clears the owner via browser form', function () {
        $admin = Usuario::factory()->administrador()->create();
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs($admin)->from(route('atractivos.index'))
            ->put(route('atractivos.update', $atractivo), ['id_usuario' => $admin->id_usuario])
            ->assertRedirect(route('atractivos.index'));

        expect($atractivo->fresh()->id_usuario)->toBe($admin->id_usuario);

        $this->actingAs($admin)->from(route('atractivos.index'))
            ->put(route('atractivos.update', $atractivo), ['id_usuario' => null])
            ->assertRedirect(route('atractivos.index'));

        expect($atractivo->fresh()->id_usuario)->toBeNull();
    });
});
