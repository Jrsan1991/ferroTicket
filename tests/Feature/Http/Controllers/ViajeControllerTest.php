<?php

use App\Models\Reserva;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use App\Models\Viaje;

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
            ->assertJsonValidationErrors(['id_ruta' => 'The selected id ruta is invalid.']);
    });

    it('returns 422 when the departure is in the past', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['fecha_hora_salida' => now()->subHour()->toDateTimeString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_salida' => 'The fecha hora salida field must be a date after now.']);
    });

    it('returns 422 when the arrival is not after the departure', function () {
        $salida = now()->addDay()->toDateTimeString();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['fecha_hora_salida' => $salida, 'fecha_hora_llegada' => $salida])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha_hora_llegada' => 'The fecha hora llegada field must be a date after fecha hora salida.']);
    });

    it('returns 422 when the available seats exceed the capacity', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('viajes.store'), ['capacidad_total' => 50, 'asientos_disponibles' => 51])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['asientos_disponibles' => 'The asientos disponibles field must be less than or equal to 50.']);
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
