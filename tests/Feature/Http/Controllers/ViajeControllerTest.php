<?php

use App\Models\Reserva;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the trips', function () {
    $this->getJson(route('viajes.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the trips soonest first with their route', function () {
        $despues = Viaje::factory()->create(['fecha_hora_salida' => now()->addDays(5)]);
        $antes = Viaje::factory()->create(['fecha_hora_salida' => now()->addDay()]);

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('viajes.index'))
            ->assertOk()
            ->assertJsonPath('0.id_viaje', $antes->id_viaje)
            ->assertJsonPath('1.id_viaje', $despues->id_viaje)
            ->assertJsonPath('0.ruta.id_ruta', $antes->id_ruta);
    });
});

describe('show', function () {
    it('shows the trip with its route', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('viajes.show', $viaje))
            ->assertOk()
            ->assertJsonPath('id_viaje', $viaje->id_viaje)
            ->assertJsonPath('ruta.id_ruta', $viaje->id_ruta);
    });
});

describe('store', function () {
    it('creates a trip with every seat available by default', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), [
                'id_ruta' => $ruta->id_ruta,
                'fecha_hora_salida' => now()->addDay()->toDateTimeString(),
                'capacidad_total' => 120,
                'precio_base' => 15.5,
            ])
            ->assertCreated()
            ->assertJsonPath('ruta.id_ruta', $ruta->id_ruta);

        expect($ruta->viajes()->sole())
            ->asientos_disponibles->toBe(120)
            ->estado_viaje->toBe('Programado');
    });

    it('returns 403 without the viajes.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('viajes.store'), [])
            ->assertForbidden();
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta', 'fecha_hora_salida', 'capacidad_total', 'precio_base']);
    });

    it('returns 422 when the route is inactive', function () {
        $ruta = RutaFerroviaria::factory()->inactiva()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['id_ruta' => $ruta->id_ruta])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_ruta' => 'El valor seleccionado en ruta no es válido.']);
    });

    it('returns 422 when the departure is in the past', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['fecha_hora_salida' => now()->subHour()->toDateTimeString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_salida' => 'El campo fecha y hora de salida debe ser una fecha posterior a ahora.']);
    });

    it('returns 422 when the arrival is not after the departure', function () {
        $salida = now()->addDay()->toDateTimeString();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['fecha_hora_salida' => $salida, 'fecha_hora_llegada' => $salida])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_llegada' => 'El campo fecha y hora de llegada debe ser una fecha posterior a fecha y hora de salida.']);
    });

    it('returns 422 when the available seats exceed the capacity', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['capacidad_total' => 50, 'asientos_disponibles' => 51])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['asientos_disponibles' => 'El campo asientos disponibles debe ser menor o igual que 50.']);
    });
});

describe('update', function () {
    it('updates the trip', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
            ->patchJson(route('viajes.update', $viaje), ['estado_viaje' => 'Cancelado'])
            ->assertOk()
            ->assertJsonPath('estado_viaje', 'Cancelado');

        expect($viaje->fresh()->estado_viaje)->toBe('Cancelado');
    });

    it('returns 422 when the seats would exceed the stored capacity', function () {
        $viaje = Viaje::factory()->create(['capacidad_total' => 50, 'asientos_disponibles' => 50]);

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
            ->patchJson(route('viajes.update', $viaje), ['asientos_disponibles' => 51])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['asientos_disponibles' => 'Los asientos disponibles no pueden superar la capacidad total.']);

        expect($viaje->fresh()->asientos_disponibles)->toBe(50);
    });

    it('returns 422 when the new departure is after the stored arrival', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
            ->patchJson(route('viajes.update', $viaje), [
                'fecha_hora_salida' => $viaje->fecha_hora_llegada->addHour()->toDateTimeString(),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_llegada' => 'La fecha de llegada debe ser posterior a la de salida.']);
    });

    it('returns 403 without the viajes.editar permission', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('viajes.update', $viaje), ['estado_viaje' => 'Cancelado'])
            ->assertForbidden();

        expect($viaje->fresh()->estado_viaje)->toBe('Programado');
    });
});

describe('destroy', function () {
    it('deletes the trip', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.eliminar'])->create())
            ->deleteJson(route('viajes.destroy', $viaje))
            ->assertOk();

        $this->assertModelMissing($viaje);
    });

    it('returns 409 when the trip has reservations', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.eliminar'])->create())
            ->deleteJson(route('viajes.destroy', $reserva->viaje))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'El viaje tiene reservas asociadas');

        $this->assertModelExists($reserva->viaje);
    });

    it('returns 403 without the viajes.eliminar permission', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('viajes.destroy', $viaje))
            ->assertForbidden();

        $this->assertModelExists($viaje);
    });
});

describe('inertia views', function () {
    it('renders viajes/Index with active routes and permissions', function () {
        Viaje::factory()->create();
        $activa = RutaFerroviaria::factory()->create(['estado_ruta' => 'Activa']);
        RutaFerroviaria::factory()->create(['estado_ruta' => 'Inactiva']);

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.editar'])->create())
            ->get(route('viajes.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('viajes/Index')
                ->has('viajes', 1)
                ->where('rutas', fn ($rutas) => collect($rutas)->contains('id_ruta', $activa->id_ruta)
                    && ! collect($rutas)->contains('estado_ruta', 'Inactiva'))
                ->where('permisos.crear', false)
                ->where('permisos.editar', true));
    });

    it('renders viajes/Show with reservation availability', function () {
        $viaje = Viaje::factory()->create(['asientos_disponibles' => 3]);

        $this->actingAs(Usuario::factory()->create())
            ->get(route('viajes.show', $viaje))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('viajes/Show')
                ->where('viaje.id_viaje', $viaje->id_viaje)
                ->where('viaje.reservas_count', 0)
                ->where('puedeReservar', true));
    });

    it('redirects back after creating and updating via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();
        $ruta = RutaFerroviaria::factory()->create(['estado_ruta' => 'Activa']);

        $this->actingAs($admin)->from(route('viajes.index'))
            ->post(route('viajes.store'), [
                'id_ruta' => $ruta->id_ruta,
                'fecha_hora_salida' => now()->addDay()->toIso8601String(),
                'capacidad_total' => 40,
                'precio_base' => 10,
            ])
            ->assertRedirect(route('viajes.index'));

        $viaje = Viaje::sole();

        $this->actingAs($admin)->from(route('viajes.index'))
            ->put(route('viajes.update', $viaje), ['precio_base' => 12])
            ->assertRedirect(route('viajes.index'));

        expect($viaje->fresh()->precio_base)->toBe('12.00');
    });

    it('keeps the trip and redirects back when deleting one with reservations via browser form', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->from(route('viajes.index'))
            ->delete(route('viajes.destroy', $reserva->viaje))
            ->assertRedirect(route('viajes.index'));

        $this->assertModelExists($reserva->viaje);
    });
});

describe('overlapping schedules', function () {
    beforeEach(function () {
        $this->ocupado = Viaje::factory()->create([
            'convoy' => 'Convoy 1',
            'fecha_hora_salida' => now()->addDay()->setTime(14, 0),
            'fecha_hora_llegada' => now()->addDay()->setTime(16, 0),
        ]);
        $this->programador = Usuario::factory()->conPermisos(['viajes.crear', 'viajes.editar'])->create();
    });

    it('rejects a trip that crosses another of the same convoy', function (int $salida, int $llegada) {
        $this->actingAs($this->programador)
            ->postJson(route('viajes.store'), [
                'id_ruta' => $this->ocupado->id_ruta,
                'fecha_hora_salida' => now()->addDay()->setTime($salida, 0)->toIso8601String(),
                'fecha_hora_llegada' => now()->addDay()->setTime($llegada, 0)->toIso8601String(),
                'capacidad_total' => 40,
                'precio_base' => 10,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_salida' => 'Convoy 1 ya tiene un viaje del']);

        expect(Viaje::count())->toBe(1);
    })->with([
        'starting before and ending inside' => [13, 15],
        'entirely inside' => [14, 15],
        'starting inside and ending after' => [15, 18],
        'covering it' => [13, 17],
    ]);

    it('accepts a trip that starts when the previous one arrives', function () {
        $this->actingAs($this->programador)
            ->postJson(route('viajes.store'), [
                'id_ruta' => $this->ocupado->id_ruta,
                'fecha_hora_salida' => now()->addDay()->setTime(16, 0)->toIso8601String(),
                'capacidad_total' => 40,
                'precio_base' => 10,
            ])
            ->assertCreated();
    });

    it('ignores cancelled and suspended trips', function (string $estado) {
        $this->ocupado->update(['estado_viaje' => $estado]);

        $this->actingAs($this->programador)
            ->postJson(route('viajes.store'), [
                'id_ruta' => $this->ocupado->id_ruta,
                'fecha_hora_salida' => now()->addDay()->setTime(14, 0)->toIso8601String(),
                'capacidad_total' => 40,
                'precio_base' => 10,
            ])
            ->assertCreated();
    })->with(['Cancelado', 'Suspendido']);

    it('rejects reprogramming or resuming into an occupied slot', function (array $previo, array $cambios) {
        $viaje = Viaje::factory()->create([
            'convoy' => 'Convoy 1',
            'fecha_hora_salida' => now()->addDays(2)->setTime(14, 0),
            'fecha_hora_llegada' => now()->addDays(2)->setTime(16, 0),
            ...$previo,
        ]);

        $this->actingAs($this->programador)
            ->patchJson(route('viajes.update', $viaje), $cambios)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_salida' => 'Convoy 1 ya tiene un viaje del']);

        expect($viaje->fresh())->estado_viaje->toBe($viaje->estado_viaje)
            ->fecha_hora_salida->toEqual($viaje->fecha_hora_salida);
    })->with([
        'a new time' => fn () => [[], [
            'fecha_hora_salida' => now()->addDay()->setTime(15, 0)->toIso8601String(),
            'fecha_hora_llegada' => now()->addDay()->setTime(17, 0)->toIso8601String(),
        ]],
        'resuming a suspended trip' => fn () => [
            [
                'estado_viaje' => 'Suspendido',
                'fecha_hora_salida' => now()->addDay()->setTime(14, 0),
                'fecha_hora_llegada' => now()->addDay()->setTime(16, 0),
            ],
            ['estado_viaje' => 'Programado'],
        ],
    ]);

    it('suspends and reschedules a departure', function () {
        $this->actingAs($this->programador)
            ->patchJson(route('viajes.update', $this->ocupado), ['estado_viaje' => 'Suspendido'])
            ->assertOk()
            ->assertJsonPath('estado_viaje', 'Suspendido');

        expect($this->ocupado->fresh()->aceptaReservas())->toBeFalse();
    });

    it('stores in UTC a departure sent with another offset', function () {
        $this->actingAs($this->programador)
            ->postJson(route('viajes.store'), [
                'id_ruta' => $this->ocupado->id_ruta,
                'convoy' => 'Convoy 2',
                'fecha_hora_salida' => '2027-03-01T09:00:00-05:00',
                'capacidad_total' => 40,
                'precio_base' => 10,
            ])
            ->assertCreated();

        expect(Viaje::where('convoy', 'Convoy 2')->sole())
            ->fecha_hora_salida->toDateTimeString()->toBe('2027-03-01 14:00:00')
            ->fecha_hora_llegada->toDateTimeString()->toBe('2027-03-01 16:00:00');
    });
});
