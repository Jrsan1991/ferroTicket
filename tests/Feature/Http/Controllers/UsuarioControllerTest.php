<?php

use App\Models\Reserva;
use App\Models\Rol;
use App\Models\Usuario;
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
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_usuario', $usuario->id_usuario)
            ->assertJsonPath('0.rol.id_rol', $usuario->id_rol)
            ->assertJsonMissingPath('0.password');
    });

    it('returns 403 when the role lacks the permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('usuarios.index'))
            ->assertForbidden();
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

    it('returns 422 when the required fields are missing', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'id_rol' => 'The id rol field is required.',
                'nombre' => 'The nombre field is required.',
                'apellido' => 'The apellido field is required.',
                'identificacion' => 'The identificacion field is required.',
                'email' => 'The email field is required.',
                'username' => 'The username field is required.',
                'password' => 'The password field is required.',
            ]);
    });

    it('returns 422 when the role does not exist', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['id_rol' => 999]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_rol' => 'The selected id rol is invalid.']);
    });

    it('returns 422 when a unique field is already taken', function (string $campo, string $valor, string $mensaje) {
        Usuario::factory()->create([$campo => $valor]);

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos([$campo => $valor]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => $mensaje]);

        expect(Usuario::where($campo, $valor)->count())->toBe(1);
    })->with([
        'email' => ['email', 'ana@example.com', 'The email has already been taken.'],
        'username' => ['username', 'ana_perez', 'The username has already been taken.'],
        'identificacion' => ['identificacion', '0102030405', 'The identificacion has already been taken.'],
    ]);

    it('returns 422 when the password confirmation does not match', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['password_confirmation' => 'otra-clave']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'The password field confirmation does not match.']);
    });

    it('returns 422 when the birth date is not in the past', function () {
        $this->actingAs(Usuario::factory()->administrador()->create())
            ->postJson(route('usuarios.store'), datosUsuarioValidos(['fecha_nacimiento' => now()->addDay()->toDateString()]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_nacimiento' => 'The fecha nacimiento field must be a date before today.']);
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

    it('returns 422 when the email belongs to another user', function () {
        $otro = Usuario::factory()->create();
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), ['email' => $otro->email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'The email has already been taken.']);

        expect($usuario->fresh()->email)->not->toBe($otro->email);
    });

    it('changes the role of the user', function () {
        $usuario = Usuario::factory()->create();
        $nuevoRol = Rol::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->patchJson(route('usuarios.update', $usuario), ['id_rol' => $nuevoRol->id_rol])
            ->assertOk()
            ->assertJsonPath('rol.id_rol', $nuevoRol->id_rol);

        expect($usuario->fresh()->id_rol)->toBe($nuevoRol->id_rol);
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
});

describe('destroy', function () {
    it('deletes the user', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('usuarios.destroy', $usuario))
            ->assertOk()
            ->assertJson(['mensaje' => 'Usuario eliminado']);

        $this->assertModelMissing($usuario);
    });

    it('returns 409 when the user has reservations', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->deleteJson(route('usuarios.destroy', $reserva->usuario))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'El usuario tiene reservas asociadas');

        $this->assertModelExists($reserva->usuario);
    });

    it('returns 403 when the role lacks the permission', function () {
        $usuario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('usuarios.destroy', $usuario))
            ->assertForbidden();

        $this->assertModelExists($usuario);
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
                ->has('usuarios', 1)
                ->where('usuarios.0.id_usuario', $usuario->id_usuario)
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
                ->where('puedeEliminar', true));

        $this->actingAs($admin)
            ->get(route('usuarios.edit', $objetivo))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('usuarios/Edit')
                ->where('usuario.id_usuario', $objetivo->id_usuario));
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

    it('redirects to usuarios.index after deleting via browser form', function () {
        $admin = Usuario::factory()->administrador()->create();
        $objetivo = Usuario::factory()->create();

        $this->actingAs($admin)
            ->delete(route('usuarios.destroy', $objetivo))
            ->assertRedirect(route('usuarios.index'));

        $this->assertModelMissing($objetivo);
    });
});
