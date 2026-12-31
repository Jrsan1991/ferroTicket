<?php

use App\Models\BitacoraAuditoria;
use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/**
 * @return array<string, mixed>
 */
function datosUsuarioValidos(array $overrides = []): array
{
    return [
        'id_rol' => Rol::factory()->create()->id_rol,
        'nombre' => 'Ana',
        'apellido' => 'Pérez',
        'identificacion' => '0102030405',
        'email' => 'ana@example.com',
        'username' => 'ana_perez',
        'telefono' => '0991234567',
        'ciudad' => 'Quito',
        'fecha_nacimiento' => '1990-05-20',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$overrides,
    ];
}

it('returns 401 when a guest requests the users', function () {
    $this->getJson(route('usuarios.index'))->assertUnauthorized();
});

it('returns 403 when the email is not verified', function () {
    $this->actingAs(Usuario::factory()->unverified()->create())
        ->getJson(route('usuarios.index'))
        ->assertForbidden();
});

describe('index', function () {
    it('lists the users with their role', function () {
        $usuario = Usuario::factory()->conPermisos(['usuarios.ver'])->create();

        $this->actingAs($usuario)
            ->getJson(route('usuarios.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $usuario->id_usuario)
            ->assertJsonPath('data.0.rol.id_rol', $usuario->id_rol)
            ->assertJsonMissingPath('data.0.password');
    });

    it('returns 403 when the role lacks the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('usuarios.index'))
            ->assertForbidden();
    });

    it('paginates the users ten at a time, newest first', function () {
        $administrador = Usuario::factory()->administrador()->create();
        Usuario::factory()->count(11)->create();

        $this->actingAs($administrador)
            ->getJson(route('usuarios.index', ['page' => 2]))
            ->assertOk()
            ->assertJsonPath('total', 12)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.id_usuario', $administrador->id_usuario);
    });

    it('returns only the users that match every filter', function () {
        $rol = Rol::factory()->create();
        $datos = ['nombre' => 'Ana', 'apellido' => 'Pérez', 'id_rol' => $rol->id_rol];
        $esperado = Usuario::factory()->create($datos);
        Usuario::factory()->inactivo()->create($datos);
        Usuario::factory()->create([...$datos, 'id_rol' => Rol::factory()]);
        Usuario::factory()->create([...$datos, 'apellido' => 'Mora']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['id_rol' => $rol->id_rol, 'estado' => 'activo', 'buscar' => 'ana pérez']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $esperado->id_usuario);
    });

    it('filters the deactivated accounts', function () {
        $inactivo = Usuario::factory()->inactivo()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['estado' => 'inactivo']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $inactivo->id_usuario);
    });

    it('finds a user by any of their details', function (string $campo, string $valor, string $busqueda) {
        $buscado = Usuario::factory()->create([$campo => $valor]);
        Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['buscar' => $busqueda]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $buscado->id_usuario);
    })->with([
        'name' => ['nombre', 'Zulema', 'zule'],
        'surname' => ['apellido', 'Quinchiguango', 'chiguan'],
        'email' => ['email', 'contacto@tren.ec', 'tren.ec'],
        'username' => ['username', 'boletero_ibarra', 'boletero_'],
        'identification' => ['identificacion', '1004567890', '004567'],
        'city' => ['ciudad', 'Otavalo', 'otaval'],
    ]);

    it('finds a user by the name of their role', function () {
        $buscado = Usuario::factory()->create(['id_rol' => Rol::factory()->create(['nombre' => 'Maquinista'])]);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['buscar' => 'maquin']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $buscado->id_usuario);
    });

    it('treats the search wildcards as plain text', function () {
        $buscado = Usuario::factory()->create(['username' => 'ana_perez']);
        Usuario::factory()->create(['username' => 'anaXperez']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['buscar' => 'ana_p']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_usuario', $buscado->id_usuario);
    });

    it('returns an empty page when no user matches', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['buscar' => 'no-existe']))
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonCount(0, 'data');
    });

    it('returns 422 when the status filter is unknown', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.index', ['estado' => 'borrado']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estado' => 'El valor seleccionado en estado no es válido.']);
    });
});

describe('show', function () {
    it('returns the user with their role', function () {
        $usuario = Usuario::factory()->create(['nombre' => 'Luis', 'apellido' => 'Mora']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.show', $usuario))
            ->assertOk()
            ->assertJsonPath('id_usuario', $usuario->id_usuario)
            ->assertJsonPath('name', 'Luis Mora')
            ->assertJsonPath('rol.id_rol', $usuario->id_rol)
            ->assertJsonMissingPath('password');
    });

    it('includes the reason of a deactivation', function () {
        $usuario = Usuario::factory()->inactivo()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.show', $usuario))
            ->assertOk()
            ->assertJsonPath('activo', false)
            ->assertJsonPath('motivo_baja', 'Baja de prueba');
    });

    it('returns 403 when the role lacks the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('usuarios.show', Usuario::factory()->create()))
            ->assertForbidden();
    });

    it('returns 404 when the user does not exist', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->getJson(route('usuarios.show', 999))
            ->assertNotFound();
    });
});

describe('store', function () {
    it('creates a user with a hashed password', function () {
        $datos = datosUsuarioValidos();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), $datos)
            ->assertCreated()
            ->assertJsonPath('email', 'ana@example.com')
            ->assertJsonPath('activo', true)
            ->assertJsonPath('rol.id_rol', $datos['id_rol'])
            ->assertJsonMissingPath('password');

        $usuario = Usuario::where('email', 'ana@example.com')->sole();

        expect($usuario)
            ->id_rol->toBe($datos['id_rol'])
            ->identificacion->toBe('0102030405')
            ->username->toBe('ana_perez')
            ->ciudad->toBe('Quito')
            ->fecha_nacimiento->toDateString()->toBe('1990-05-20');
        expect(Hash::check('password', $usuario->password))->toBeTrue();
    });

    it('stores the email in lowercase', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['email' => 'Ana@Example.com']))
            ->assertCreated()
            ->assertJsonPath('email', 'ana@example.com');
    });

    it('returns 422 when the email only differs in case from a registered one', function () {
        Usuario::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['email' => 'ANA@Example.com']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'El valor de correo electrónico ya está registrado.']);
    });

    it('returns 403 when the role lacks the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos())
            ->assertForbidden();

        $this->assertDatabaseMissing('usuarios', ['email' => 'ana@example.com']);
    });

    it('returns 403 when a non-administrator assigns the administrator role', function () {
        $datos = datosUsuarioValidos(['id_rol' => Rol::factory()->administrador()->create()->id_rol]);

        $this->actingAs(Usuario::factory()->conPermisos(['usuarios.crear'])->create())
            ->postJson(route('usuarios.store'), $datos)
            ->assertForbidden();

        $this->assertDatabaseMissing('usuarios', ['email' => 'ana@example.com']);
    });

    it('returns 403 when a non-administrator assigns a role with permissions', function () {
        $datos = datosUsuarioValidos(['id_rol' => Rol::factory()->conPermisos(['pagos.ver'])->create()->id_rol]);

        $this->actingAs(Usuario::factory()->conPermisos(['usuarios.crear'])->create())
            ->postJson(route('usuarios.store'), $datos)
            ->assertForbidden();

        $this->assertDatabaseMissing('usuarios', ['email' => 'ana@example.com']);
    });

    it('returns 422 when the required fields are missing', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'id_rol' => 'El campo rol es obligatorio.',
                'nombre' => 'El campo nombre es obligatorio.',
                'apellido' => 'El campo apellido es obligatorio.',
                'identificacion' => 'El campo identificación es obligatorio.',
                'email' => 'El campo correo electrónico es obligatorio.',
                'username' => 'El campo nombre de usuario es obligatorio.',
                'password' => 'El campo contraseña es obligatorio.',
            ]);
    });

    it('returns 422 when the role does not exist', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['id_rol' => 999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_rol' => 'El valor seleccionado en rol no es válido.']);
    });

    it('returns 422 when a unique field is already taken', function (string $campo, string $valor, string $mensaje) {
        Usuario::factory()->create([$campo => $valor]);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos([$campo => $valor]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => $mensaje]);

        expect(Usuario::where($campo, $valor)->count())->toBe(1);
    })->with([
        'email' => ['email', 'ana@example.com', 'El valor de correo electrónico ya está registrado.'],
        'username' => ['username', 'ana_perez', 'El valor de nombre de usuario ya está registrado.'],
        'identificacion' => ['identificacion', '0102030405', 'El valor de identificación ya está registrado.'],
    ]);

    it('returns 422 when the name does not fit in the database', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['nombre' => str_repeat('a', 61)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'El campo nombre no debe tener más de 60 caracteres.']);
    });

    it('returns 422 when the password confirmation does not match', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['password_confirmation' => 'otra-clave']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'La confirmación de contraseña no coincide.']);
    });

    it('returns 422 when the birth date is not in the past', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['fecha_nacimiento' => now()->addDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_nacimiento' => 'El campo fecha de nacimiento debe ser una fecha anterior a hoy.']);
    });
});

describe('real-time validation', function () {
    it('validates only the requested field', function () {
        Usuario::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->withPrecognition()
            ->withHeader('Precognition-Validate-Only', 'email')
            ->postJson(route('usuarios.store'), ['email' => 'ana@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'El valor de correo electrónico ya está registrado.'])
            ->assertJsonMissingValidationErrors(['nombre']);
    });

    it('does not create the user when the data is valid', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->withPrecognition()
            ->postJson(route('usuarios.store'), datosUsuarioValidos())
            ->assertSuccessfulPrecognition();

        $this->assertDatabaseMissing('usuarios', ['email' => 'ana@example.com']);
    });

    it('returns 403 without revealing registered emails to a user without permission', function () {
        Usuario::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs(Usuario::factory()->create())
            ->withPrecognition()
            ->withHeader('Precognition-Validate-Only', 'email')
            ->postJson(route('usuarios.store'), ['email' => 'ana@example.com'])
            ->assertForbidden();
    });

    it('validates the edit form against the other accounts only', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->withPrecognition()
            ->withHeader('Precognition-Validate-Only', 'email')
            ->patchJson(route('usuarios.update', $usuario), ['email' => $usuario->email])
            ->assertSuccessfulPrecognition();
    });
});

describe('update', function () {
    it('updates only the given fields', function () {
        $usuario = Usuario::factory()->create(['nombre' => 'Luis', 'apellido' => 'Mora']);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), ['nombre' => 'Carlos'])
            ->assertOk()
            ->assertJsonPath('nombre', 'Carlos')
            ->assertJsonPath('apellido', 'Mora');

        expect($usuario->fresh())
            ->nombre->toBe('Carlos')
            ->apellido->toBe('Mora');
    });

    it('records who made the last edit', function () {
        $administrador = Usuario::factory()->administrador()->create();
        $usuario = Usuario::factory()->create();

        $this->actingAs($administrador)
            ->patchJson(route('usuarios.update', $usuario), ['nombre' => 'Carlos'])
            ->assertOk();

        expect($usuario->fresh()->updated_by)->toBe($administrador->id_usuario);
    });

    it('allows the user to keep their own unique values', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), [
                'email' => $usuario->email,
                'username' => $usuario->username,
                'identificacion' => $usuario->identificacion,
            ])
            ->assertOk();
    });

    it('returns 422 when the email belongs to another user, whatever its case', function () {
        $otro = Usuario::factory()->create(['email' => 'otro@example.com']);
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), ['email' => 'Otro@Example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'El valor de correo electrónico ya está registrado.']);

        expect($usuario->fresh()->email)->not->toBe($otro->email);
    });

    it('changes the role of the user and records it in the audit log', function () {
        $usuario = Usuario::factory()->create();
        $rolAnterior = $usuario->id_rol;
        $nuevoRol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), ['id_rol' => $nuevoRol->id_rol])
            ->assertOk()
            ->assertJsonPath('rol.id_rol', $nuevoRol->id_rol);

        expect($usuario->fresh()->id_rol)->toBe($nuevoRol->id_rol);
        expect(BitacoraAuditoria::where('entidad', 'Usuario')->sole())
            ->id_entidad->toBe($usuario->id_usuario)
            ->valores_anteriores->toBe(['id_rol' => $rolAnterior])
            ->valores_nuevos->toBe(['id_rol' => $nuevoRol->id_rol]);
    });

    it('applies the new role to a session that is already open', function () {
        $usuario = Usuario::factory()->create();
        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password']);
        $this->getJson(route('usuarios.index'))->assertForbidden();

        $usuario->update(['id_rol' => Rol::factory()->conPermisos(['usuarios.ver'])->create()->id_rol]);
        Auth::forgetGuards();

        $this->getJson(route('usuarios.index'))->assertOk();
    });

    it('stores a new password hashed', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), [
                'password' => 'nueva-clave',
                'password_confirmation' => 'nueva-clave',
            ])
            ->assertOk();

        expect(Hash::check('nueva-clave', $usuario->fresh()->password))->toBeTrue();
    });

    it('returns 403 when a non-administrator edits an administrator', function () {
        $administrador = Usuario::factory()->administrador()->create(['nombre' => 'Luis']);

        $this->actingAs(Usuario::factory()->conPermisos(['usuarios.editar'])->create())
            ->patchJson(route('usuarios.update', $administrador), ['nombre' => 'Carlos'])
            ->assertForbidden();

        expect($administrador->fresh()->nombre)->toBe('Luis');
    });

    it('returns 403 when a non-administrator grants the administrator role', function () {
        $editor = Usuario::factory()->conPermisos(['usuarios.editar'])->create();
        $rolAdministrador = Rol::factory()->administrador()->create();

        $this->actingAs($editor)
            ->patchJson(route('usuarios.update', $editor), ['id_rol' => $rolAdministrador->id_rol])
            ->assertForbidden();

        expect($editor->fresh()->id_rol)->not->toBe($rolAdministrador->id_rol);
    });

    it('returns 403 when a non-administrator changes a role', function () {
        $usuario = Usuario::factory()->create();
        $rolOriginal = $usuario->id_rol;

        $this->actingAs(Usuario::factory()->conPermisos(['usuarios.editar'])->create())
            ->patchJson(route('usuarios.update', $usuario), ['id_rol' => Rol::factory()->create()->id_rol])
            ->assertForbidden();

        expect($usuario->fresh()->id_rol)->toBe($rolOriginal);
    });

    it('lets a non-administrator edit other data when the role is sent unchanged', function () {
        $usuario = Usuario::factory()->conPermisos(['pagos.ver'])->create();

        $this->actingAs(Usuario::factory()->conPermisos(['usuarios.editar', 'pagos.ver'])->create())
            ->patchJson(route('usuarios.update', $usuario), ['nombre' => 'Carlos', 'id_rol' => $usuario->id_rol])
            ->assertOk()
            ->assertJsonPath('nombre', 'Carlos');
    });
});

describe('destroy', function () {
    it('deactivates the account without deleting it', function () {
        $administrador = Usuario::factory()->administrador()->create();
        $usuario = Usuario::factory()->create();

        $this->actingAs($administrador)
            ->deleteJson(route('usuarios.destroy', $usuario), ['motivo' => 'Fin de contrato'])
            ->assertOk()
            ->assertJson(['mensaje' => 'Usuario desactivado']);

        expect($usuario->fresh())
            ->activo->toBeFalse()
            ->motivo_baja->toBe('Fin de contrato')
            ->fecha_baja->not->toBeNull()
            ->updated_by->toBe($administrador->id_usuario);
        expect(BitacoraAuditoria::sole())
            ->accion->toBe('Desactivar')
            ->id_entidad->toBe($usuario->id_usuario);
    });

    it('keeps the reservations of a deactivated user', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('usuarios.destroy', $reserva->usuario), ['motivo' => 'Cuenta duplicada'])
            ->assertOk();

        $this->assertModelExists($reserva);
        expect($reserva->usuario->fresh()->activo)->toBeFalse();
    });

    it('returns 422 when the reason is missing', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('usuarios.destroy', $usuario))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['motivo' => 'El campo motivo es obligatorio.']);

        expect($usuario->fresh()->activo)->toBeTrue();
    });

    it('returns 403 when an administrator deactivates their own account', function () {
        $administrador = Usuario::factory()->administrador()->create();

        $this->actingAs($administrador)
            ->deleteJson(route('usuarios.destroy', $administrador), ['motivo' => 'Prueba'])
            ->assertForbidden();

        expect($administrador->fresh()->activo)->toBeTrue();
    });

    it('returns 403 when the account is already inactive', function () {
        $usuario = Usuario::factory()->inactivo()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('usuarios.destroy', $usuario), ['motivo' => 'Otro motivo'])
            ->assertForbidden();

        expect($usuario->fresh()->motivo_baja)->toBe('Baja de prueba');
    });

    it('returns 403 when the role lacks the permission', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('usuarios.destroy', $usuario), ['motivo' => 'Prueba'])
            ->assertForbidden();

        expect($usuario->fresh()->activo)->toBeTrue();
    });
});

describe('inertia views', function () {
    it('renders the usuarios/Index page for authorized users', function () {
        $usuario = Usuario::factory()->conPermisos(['usuarios.ver'])->create();

        $this->actingAs($usuario)
            ->get(route('usuarios.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('usuarios/Index')
                ->has('usuarios.data', 1)
                ->where('usuarios.data.0.id_usuario', $usuario->id_usuario)
                ->where('resumen.total', 1)
                ->where('resumen.activos', 1)
                ->where('permisos.crear', false));
    });

    it('renders usuarios/Create hiding administrator roles from non-administrators', function () {
        Rol::factory()->administrador()->create();
        $rolOperativo = Rol::factory()->create(['nombre' => 'Operador', 'tipo_rol' => 'Operador']);
        $creador = Usuario::factory()->conPermisos(['usuarios.crear'])->create();

        $this->actingAs($creador)
            ->get(route('usuarios.create'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('usuarios/Create')
                ->where('roles', fn ($roles) => collect($roles)->contains('id_rol', $rolOperativo->id_rol)
                    && ! collect($roles)->contains('tipo_rol', 'Administrador')));
    });

    it('renders usuarios/Show and usuarios/Edit for an administrator', function () {
        $admin = Usuario::factory()->administrador()->create();
        $objetivo = Usuario::factory()->create();

        $this->actingAs($admin)
            ->get(route('usuarios.show', $objetivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('usuarios/Show')
                ->where('usuario.id_usuario', $objetivo->id_usuario)
                ->where('puedeEditar', true)
                ->where('puedeCambiarRol', true)
                ->has('roles', 2)
                ->where('puedeEliminar', true));

        $this->actingAs($admin)
            ->get(route('usuarios.edit', $objetivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('usuarios/Edit')
                ->where('usuario.id_usuario', $objetivo->id_usuario)
                ->where('puedeCambiarRol', true));
    });

    it('does not offer role changes to non-administrators', function () {
        $editor = Usuario::factory()->conPermisos(['usuarios.ver', 'usuarios.editar'])->create();
        $objetivo = Usuario::factory()->create();

        $this->actingAs($editor)
            ->get(route('usuarios.show', $objetivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('puedeCambiarRol', false)
                ->has('roles', 0));

        $this->actingAs($editor)
            ->get(route('usuarios.edit', $objetivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('puedeCambiarRol', false));
    });

    it('redirects to usuarios.show after creating and updating via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();
        $datos = datosUsuarioValidos();

        $this->actingAs($admin)
            ->post(route('usuarios.store'), $datos)
            ->assertRedirect();

        $creado = Usuario::where('email', 'ana@example.com')->sole();

        $this->actingAs($admin)
            ->patch(route('usuarios.update', $creado), ['nombre' => 'Mariana'])
            ->assertRedirect(route('usuarios.show', $creado));

        expect($creado->fresh()->nombre)->toBe('Mariana');
    });

    it('redirects to usuarios.index after deactivating via browser form', function () {
        $admin = Usuario::factory()->administrador()->create();
        $objetivo = Usuario::factory()->create();

        $this->actingAs($admin)
            ->delete(route('usuarios.destroy', $objetivo), ['motivo' => 'Fin de contrato'])
            ->assertRedirect(route('usuarios.index'));

        expect($objetivo->fresh()->activo)->toBeFalse();
    });
});
