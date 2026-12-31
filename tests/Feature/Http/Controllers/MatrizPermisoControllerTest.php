<?php

use App\Models\Rol;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

describe('edit', function () {
    it('renders the matrix with every role for an administrator', function () {
        Rol::factory()->conPermisos(['pagos.ver'])->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->get(route('roles.matriz.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('roles/Matriz')
                ->has('roles', 2)
                ->where('roles.0.permisos', ['pagos.ver'])
                ->where('puedeGestionar', true));
    });

    it('is read-only for users who can only view roles', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['roles.ver'])->create())
            ->get(route('roles.matriz.edit'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('puedeGestionar', false));
    });

    it('returns 403 without the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->get(route('roles.matriz.edit'))
            ->assertForbidden();
    });
});

describe('update', function () {
    it('saves the permissions of each role and audits the ones that changed', function () {
        $boleteria = Rol::factory()->conPermisos(['boletos.ver'])->create();
        $control = Rol::factory()->conPermisos(['boletos.ver'])->create();
        $sinCambios = Rol::factory()->conPermisos(['pagos.ver'])->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->from(route('roles.matriz.edit'))
            ->put(route('roles.matriz.update'), ['matriz' => [
                $boleteria->id_rol => ['boletos.ver', 'boletos.anular'],
                $control->id_rol => [],
                $sinCambios->id_rol => ['pagos.ver'],
            ]])
            ->assertRedirect(route('roles.matriz.edit'))
            ->assertSessionHasNoErrors();

        expect($boleteria->fresh()->permisos)->toEqualCanonicalizing(['boletos.ver', 'boletos.anular'])
            ->and($control->fresh()->permisos)->toBe([]);

        $this->assertDatabaseCount('bitacora_auditoria', 2);
        $this->assertDatabaseHas('bitacora_auditoria', ['entidad' => 'Rol', 'id_entidad' => $control->id_rol]);
    });

    it('never stores individual permissions on an administrator role', function () {
        $administrador = Usuario::factory()->administrador()->create();

        $this->actingAs($administrador)
            ->put(route('roles.matriz.update'), ['matriz' => [$administrador->id_rol => ['pagos.ver']]])
            ->assertSessionHasNoErrors();

        expect($administrador->rol->fresh()->permisos)->toBe([]);
    });

    it('rejects a permission that is not in the catalog', function () {
        $rol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->put(route('roles.matriz.update'), ['matriz' => [$rol->id_rol => ['sistema.destruir']]])
            ->assertSessionHasErrors("matriz.{$rol->id_rol}.0");

        expect($rol->fresh()->permisos)->toBe([]);
    });

    it('returns 403 for non-administrators, even to their own role', function () {
        $usuario = Usuario::factory()->conPermisos(['roles.ver'])->create();

        $this->actingAs($usuario)
            ->put(route('roles.matriz.update'), ['matriz' => [$usuario->id_rol => ['usuarios.editar']]])
            ->assertForbidden();

        expect($usuario->rol->fresh()->permisos)->toBe(['roles.ver']);
    });
});
