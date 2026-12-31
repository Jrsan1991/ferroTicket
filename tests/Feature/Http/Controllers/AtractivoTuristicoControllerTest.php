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
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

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
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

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
            ->assertJsonPath('estado', 'Pendiente');

        expect($ruta->atractivos()->sole())
            ->categoria->toBe('Gastronomía')
            ->estado->toBe('Pendiente');
    });

    it('creates an authorized attraction with the atractivos.acreditar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear', 'atractivos.acreditar'])->create())
            ->postJson(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre_emprendimiento' => 'Dulces de Salinas',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Dulces artesanales de la comunidad.',
                'estado' => 'Autorizado',
            ])
            ->assertCreated();

        expect($ruta->atractivos()->sole()->estado)->toBe('Autorizado');
    });

    it('returns 403 when creating an authorized attraction without the atractivos.acreditar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.crear'])->create())
            ->postJson(route('atractivos.store'), [
                'id_ruta' => $ruta->id_ruta,
                'nombre_emprendimiento' => 'Dulces de Salinas',
                'categoria' => 'Gastronomía',
                'descripcion' => 'Dulces artesanales de la comunidad.',
                'estado' => 'Autorizado',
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

    it('accepts an unchanged state without the atractivos.acreditar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Pendiente', 'categoria' => 'Artesanía'])
            ->assertOk();
    });

    it('moves between states with the atractivos.acreditar permission', function (string $actual, string $nuevo) {
        $atractivo = AtractivoTuristico::factory()->create(['estado' => $actual]);

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar', 'atractivos.acreditar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => $nuevo])
            ->assertOk()
            ->assertJsonPath('estado', $nuevo);

        expect($atractivo->fresh()->estado)->toBe($nuevo);
    })->with([
        'approve' => ['Pendiente', 'Autorizado'],
        'deactivate' => ['Autorizado', 'Inactivo'],
        'reactivate' => ['Inactivo', 'Autorizado'],
        'send back to review' => ['Autorizado', 'Pendiente'],
    ]);

    it('returns 403 when changing the state without the atractivos.acreditar permission', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Autorizado'])
            ->assertForbidden();

        expect($atractivo->fresh()->estado)->toBe('Pendiente');
    });

    it('returns 422 for an unknown state', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('atractivos.update', $atractivo), ['estado' => 'Publicado'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('estado');
    });

    it('sends an edited authorized attraction back to review', function () {
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.editar'])->create())
            ->patchJson(route('atractivos.update', $atractivo), ['descripcion' => 'Texto sin revisar.'])
            ->assertOk()
            ->assertJsonPath('estado', 'Pendiente');
    });

    it('keeps it published when nothing changes or the editor can approve', function (array $permisos, array $datos) {
        $atractivo = AtractivoTuristico::factory()->autorizado()->create(['categoria' => 'Naturaleza']);

        $this->actingAs(Usuario::factory()->conPermisos($permisos)->create())
            ->patchJson(route('atractivos.update', $atractivo), $datos)
            ->assertOk()
            ->assertJsonPath('estado', 'Autorizado');
    })->with([
        'same values' => [['atractivos.editar'], ['categoria' => 'Naturaleza']],
        'approver edits' => [['atractivos.editar', 'atractivos.acreditar'], ['categoria' => 'Artesanía']],
    ]);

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
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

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

describe('visibility', function () {
    it('lists only authorized attractions, plus their own, to those who do not manage the catalog', function () {
        $turista = Usuario::factory()->create();
        AtractivoTuristico::factory()->autorizado()->create(['nombre_emprendimiento' => 'A publicado']);
        AtractivoTuristico::factory()->create(['nombre_emprendimiento' => 'B pendiente']);
        AtractivoTuristico::factory()->create(['nombre_emprendimiento' => 'C propio', 'id_usuario' => $turista->id_usuario]);

        $this->actingAs($turista)
            ->getJson(route('atractivos.index'))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.nombre_emprendimiento', 'A publicado')
            ->assertJsonPath('1.nombre_emprendimiento', 'C propio');

        $this->actingAs(Usuario::factory()->conPermisos(['atractivos.acreditar'])->create())
            ->getJson(route('atractivos.index'))
            ->assertJsonCount(3);
    });

    it('returns 403 for an unauthorized attraction of someone else', function (string $estado) {
        $atractivo = AtractivoTuristico::factory()->create(['estado' => $estado]);

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('atractivos.show', $atractivo))
            ->assertForbidden();
    })->with(['Pendiente', 'Inactivo']);
});

describe('responsable', function () {
    it('offers the users as possible owners only to those who manage attractions', function () {
        $responsable = Usuario::factory()->create();
        AtractivoTuristico::factory()->autorizado()->create(['id_usuario' => $responsable->id_usuario]);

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
