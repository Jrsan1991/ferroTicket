<?php

use App\Models\Rol;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the roles', function () {
    $this->getJson(route('roles.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the roles', function () {
        $usuario = Usuario::factory()->conPermisos(['roles.ver'])->create();

        $this->actingAs($usuario)
            ->getJson(route('roles.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_rol', $usuario->id_rol)
            ->assertJsonPath('0.permisos', ['roles.ver']);
    });

    it('returns 403 when the role lacks the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('roles.index'))
            ->assertForbidden();
    });
});

describe('store', function () {
    it('creates a role', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('roles.store'), [
                'nombre' => 'Boletería',
                'tipo_rol' => 'Boleteria',
                'permisos' => ['usuarios.ver'],
            ])
            ->assertCreated()
            ->assertJsonPath('nombre', 'Boletería');

        $rol = Rol::where('nombre', 'Boletería')->sole();

        expect($rol)
            ->tipo_rol->toBe('Boleteria')
            ->permisos->toBe(['usuarios.ver']);
    });

    it('returns 403 when the user is not an administrator', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['roles.ver'])->create())
            ->postJson(route('roles.store'), ['nombre' => 'Boletería', 'tipo_rol' => 'Boleteria'])
            ->assertForbidden();

        $this->assertDatabaseMissing('roles', ['nombre' => 'Boletería']);
    });

    it('returns 422 when the name is already taken', function () {
        Rol::factory()->create(['nombre' => 'Boletería']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('roles.store'), ['nombre' => 'Boletería', 'tipo_rol' => 'Boleteria'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'El valor de nombre ya está registrado.']);
    });
});

describe('update', function () {
    it('updates the role', function () {
        $rol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('roles.update', $rol), ['permisos' => ['roles.ver']])
            ->assertOk()
            ->assertJsonPath('permisos', ['roles.ver']);

        expect($rol->fresh()->permisos)->toBe(['roles.ver']);
    });

    it('returns 403 when the user is not an administrator', function () {
        $usuario = Usuario::factory()->conPermisos(['roles.ver'])->create();

        $this->actingAs($usuario)
            ->patchJson(route('roles.update', $usuario->rol), ['tipo_rol' => 'Administrador'])
            ->assertForbidden();

        expect($usuario->rol->fresh()->tipo_rol)->not->toBe('Administrador');
    });
});

describe('destroy', function () {
    it('deletes the role', function () {
        $rol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('roles.destroy', $rol))
            ->assertOk()
            ->assertJson(['mensaje' => 'Rol eliminado']);

        $this->assertModelMissing($rol);
    });

    it('returns 409 when the role has users assigned', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('roles.destroy', $usuario->rol))
            ->assertConflict()
            ->assertExactJson(['mensaje' => 'El rol tiene usuarios asignados']);

        $this->assertModelExists($usuario->rol);
        $this->assertModelExists($usuario);
    });

    it('returns 403 when the user is not an administrator', function () {
        $rol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['roles.ver'])->create())
            ->deleteJson(route('roles.destroy', $rol))
            ->assertForbidden();

        $this->assertModelExists($rol);
    });
});

describe('inertia views', function () {
    it('renders the roles/Index page with user counts and management ability', function () {
        $admin = Usuario::factory()->administrador()->create();

        $this->actingAs($admin)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('roles/Index')
                ->has('roles', 1)
                ->where('roles.0.usuarios_count', 1)
                ->where('puedeGestionar', true)
                ->has('permisosDisponibles'));
    });

    it('renders roles/Index as read-only for non-administrators', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['roles.ver'])->create())
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('puedeGestionar', false));
    });

    it('redirects back after creating, updating and deleting via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();

        $this->actingAs($admin)
            ->from(route('roles.index'))
            ->post(route('roles.store'), ['nombre' => 'Boletería', 'tipo_rol' => 'Boleteria', 'permisos' => ['boletos.ver']])
            ->assertRedirect(route('roles.index'));

        $rol = Rol::where('nombre', 'Boletería')->sole();

        $this->actingAs($admin)
            ->from(route('roles.index'))
            ->put(route('roles.update', $rol), ['nombre' => 'Boletería 2'])
            ->assertRedirect(route('roles.index'));

        expect($rol->fresh()->nombre)->toBe('Boletería 2');

        $this->actingAs($admin)
            ->from(route('roles.index'))
            ->delete(route('roles.destroy', $rol))
            ->assertRedirect(route('roles.index'));

        $this->assertModelMissing($rol);
    });

    it('keeps the role when deleting one with users via browser form', function () {
        $admin = Usuario::factory()->administrador()->create();

        $this->actingAs($admin)
            ->from(route('roles.index'))
            ->delete(route('roles.destroy', $admin->rol))
            ->assertRedirect(route('roles.index'));

        $this->assertModelExists($admin->rol);
    });
});
