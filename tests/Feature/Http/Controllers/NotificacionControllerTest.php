<?php

use App\Models\Notificacion;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the notifications', function () {
    $this->getJson(route('notificaciones.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists only the notifications of the authenticated user', function () {
        $usuario = Usuario::factory()->create();
        $propia = Notificacion::factory()->for($usuario, 'usuario')->create();
        Notificacion::factory()->create();

        $this->actingAs($usuario)
            ->getJson(route('notificaciones.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_notificacion', $propia->id_notificacion);
    });
});

describe('store', function () {
    it('sends a notification to the given user', function () {
        $destinatario = Usuario::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['notificaciones.enviar'])->create())
            ->postJson(route('notificaciones.store'), [
                'id_usuario' => $destinatario->id_usuario,
                'titulo' => 'Retraso',
                'mensaje' => 'El viaje saldra 30 minutos tarde.',
                'tipo' => 'Viaje',
            ])
            ->assertCreated();

        expect($destinatario->notificaciones()->sole())
            ->titulo->toBe('Retraso')
            ->tipo->toBe('Viaje')
            ->leida->toBeFalse();
    });

    it('returns 403 without the notificaciones.enviar permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('notificaciones.store'), [])
            ->assertForbidden();
    });
});

describe('update', function () {
    it('marks the notification as read', function () {
        $notificacion = Notificacion::factory()->create();

        $this->actingAs($notificacion->usuario)
            ->patchJson(route('notificaciones.update', $notificacion))
            ->assertOk()
            ->assertJsonPath('leida', true);

        expect($notificacion->fresh()->fecha_lectura)->not->toBeNull();
    });

    it('returns 403 for a notification of another user', function () {
        $notificacion = Notificacion::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('notificaciones.update', $notificacion))
            ->assertForbidden();

        expect($notificacion->fresh()->leida)->toBeFalse();
    });
});

describe('destroy', function () {
    it('deletes the notification of the user', function () {
        $notificacion = Notificacion::factory()->create();

        $this->actingAs($notificacion->usuario)
            ->deleteJson(route('notificaciones.destroy', $notificacion))
            ->assertOk();

        $this->assertModelMissing($notificacion);
    });
});

describe('inertia views', function () {
    it('renders notificaciones/Index with only the own notifications', function () {
        $usuario = Usuario::factory()->create();
        $propia = Notificacion::factory()->for($usuario, 'usuario')->create();
        Notificacion::factory()->create();

        $this->actingAs($usuario)
            ->get(route('notificaciones.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('notificaciones/Index')
                ->has('notificaciones', 1)
                ->where('notificaciones.0.id_notificacion', $propia->id_notificacion)
                ->has('usuarios', 0)
                ->where('puedeEnviar', false));
    });

    it('offers the recipients only to users who can send notifications', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['notificaciones.enviar'])->create())
            ->get(route('notificaciones.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('usuarios', 1)
                ->missing('usuarios.0.email')
                ->where('puedeEnviar', true));
    });

    it('sends, marks as read and deletes via browser forms', function () {
        $emisor = Usuario::factory()->conPermisos(['notificaciones.enviar'])->create();
        $destinatario = Usuario::factory()->create();

        $this->actingAs($emisor)->from(route('notificaciones.index'))
            ->post(route('notificaciones.store'), [
                'id_usuario' => $destinatario->id_usuario,
                'titulo' => 'Aviso',
                'mensaje' => 'Mensaje de prueba',
            ])
            ->assertRedirect(route('notificaciones.index'));

        $notificacion = Notificacion::sole();

        $this->actingAs($destinatario)->from(route('notificaciones.index'))
            ->put(route('notificaciones.update', $notificacion))
            ->assertRedirect(route('notificaciones.index'));

        expect($notificacion->fresh()->leida)->toBeTrue();

        $this->actingAs($destinatario)->from(route('notificaciones.index'))
            ->delete(route('notificaciones.destroy', $notificacion))
            ->assertRedirect(route('notificaciones.index'));

        $this->assertModelMissing($notificacion);
    });
});
