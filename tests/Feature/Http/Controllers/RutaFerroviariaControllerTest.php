<?php

use App\Models\AtractivoTuristico;
use App\Models\Estacion;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

it('returns 401 when a guest requests the routes', function () {
    $this->getJson(route('rutas.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the routes for any authenticated user', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('rutas.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_ruta', $ruta->id_ruta);
    });
});

describe('show', function () {
    it('shows the route with its attractions', function () {
        $atractivo = AtractivoTuristico::factory()->autorizado()->create();

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('rutas.show', $atractivo->ruta))
            ->assertOk()
            ->assertJsonPath('id_ruta', $atractivo->id_ruta)
            ->assertJsonPath('atractivos.0.id_atractivo', $atractivo->id_atractivo);
    });
});

describe('store', function () {
    it('creates a route with its stops in order and takes both ends from them', function () {
        $paradas = Estacion::factory()
            ->forEachSequence(['nombre' => 'Ibarra'], ['nombre' => 'Mirador'], ['nombre' => 'Salinas'])
            ->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), [
                'codigo_ruta' => 'RT-001',
                'nombre' => 'Tren de la Libertad',
                'paradas' => $paradas->modelKeys(),
                'distancia_km' => 30.1,
            ])
            ->assertCreated()
            ->assertJsonPath('codigo_ruta', 'RT-001')
            ->assertJsonPath('paradas.1.nombre', 'Mirador');

        $ruta = RutaFerroviaria::where('codigo_ruta', 'RT-001')->sole();

        expect($ruta)
            ->estacion_origen->toBe('Ibarra')
            ->estacion_destino->toBe('Salinas')
            ->estado_ruta->toBe('Activa')
            ->and($ruta->paradas->pluck('nombre')->all())->toBe(['Ibarra', 'Mirador', 'Salinas']);
    });

    it('returns 403 without the rutas.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('rutas.store'), ['codigo_ruta' => 'RT-001'])
            ->assertForbidden();

        $this->assertDatabaseMissing('rutas_ferroviarias', ['codigo_ruta' => 'RT-001']);
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_ruta', 'nombre', 'paradas', 'distancia_km']);
    });

    it('returns 422 when the code is already taken', function () {
        RutaFerroviaria::factory()->create(['codigo_ruta' => 'RT-001']);

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), ['codigo_ruta' => 'RT-001'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_ruta' => 'El valor de código de ruta ya está registrado.']);
    });

    it('returns 422 when the stops are not a valid sequence', function (Closure $paradas, string $campo, string $mensaje) {
        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->postJson(route('rutas.store'), ['paradas' => $paradas()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$campo => $mensaje]);
    })->with([
        'a single station' => [
            fn () => [Estacion::factory()->create()->id_estacion],
            'paradas',
            'La ruta necesita al menos una estación de origen y una de destino.',
        ],
        'the same station twice' => [
            fn () => array_fill(0, 2, Estacion::factory()->create()->id_estacion),
            'paradas.1',
            'Una estación no puede repetirse en la misma ruta.',
        ],
        'an inactive station' => [
            fn () => [Estacion::factory()->create()->id_estacion, Estacion::factory()->inactiva()->create()->id_estacion],
            'paradas.1',
            'La parada seleccionada no existe o está inactiva.',
        ],
    ]);
});

describe('update', function () {
    it('updates the route', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['estado_ruta' => 'Inactiva'])
            ->assertOk()
            ->assertJsonPath('estado_ruta', 'Inactiva');

        expect($ruta->fresh()->estado_ruta)->toBe('Inactiva');
    });

    it('allows keeping the route its own code', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['codigo_ruta' => $ruta->codigo_ruta])
            ->assertOk();
    });

    it('returns 403 without the rutas.editar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('rutas.update', $ruta), ['estado_ruta' => 'Inactiva'])
            ->assertForbidden();

        expect($ruta->fresh()->estado_ruta)->toBe('Activa');
    });

    it('replaces the stops keeping the new order', function () {
        $ruta = RutaFerroviaria::factory()->conParadas('Ibarra', 'Salinas')->create();
        [$ibarra, $salinas] = $ruta->paradas()->get()->all();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['paradas' => [$salinas->id_estacion, $ibarra->id_estacion]])
            ->assertOk();

        expect($ruta->fresh())
            ->estacion_origen->toBe('Salinas')
            ->estacion_destino->toBe('Ibarra')
            ->and($ruta->paradas()->pluck('nombre')->all())->toBe(['Salinas', 'Ibarra']);
    });

    it('refuses to deactivate a route with active trips', function (string $estado, int $horas) {
        $viaje = Viaje::factory()->create([
            'estado_viaje' => $estado,
            'fecha_hora_salida' => now()->addHours($horas),
            'fecha_hora_llegada' => now()->addHours($horas + 3),
        ]);

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $viaje->ruta), ['estado_ruta' => 'Inactiva'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['estado_ruta' => 'No se puede desactivar la ruta porque tiene viajes activos.']);

        expect($viaje->ruta->fresh()->estado_ruta)->toBe('Activa');
    })->with([
        'scheduled ahead' => ['Programado', 24],
        'suspended ahead' => ['Suspendido', 24],
        'under way' => ['En curso', -1],
    ]);

    it('deactivates a route whose trips are cancelled or already gone', function () {
        $ruta = RutaFerroviaria::factory()->create();
        Viaje::factory()->for($ruta, 'ruta')->cancelado()->create();
        Viaje::factory()->for($ruta, 'ruta')->create([
            'estado_viaje' => 'Finalizado',
            'fecha_hora_salida' => now()->subDays(2),
            'fecha_hora_llegada' => now()->subDays(2)->addHours(3),
        ]);

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->patchJson(route('rutas.update', $ruta), ['estado_ruta' => 'Inactiva'])
            ->assertOk();

        expect($ruta->fresh()->estado_ruta)->toBe('Inactiva');
    });
});

describe('publication', function () {
    it('shows inactive routes only to those who manage routes', function () {
        $inactiva = RutaFerroviaria::factory()->inactiva()->create();
        $turista = Usuario::factory()->create();

        $this->actingAs($turista)->getJson(route('rutas.index'))->assertJsonCount(0);
        $this->actingAs($turista)->getJson(route('rutas.show', $inactiva))->assertForbidden();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.editar'])->create())
            ->getJson(route('rutas.index'))
            ->assertJsonCount(1);
    });
});

describe('destroy', function () {
    it('deletes a route without trips or attractions', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $ruta))
            ->assertOk();

        $this->assertModelMissing($ruta);
    });

    it('returns 409 when the route has tourist attractions', function () {
        $atractivo = AtractivoTuristico::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $atractivo->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene atractivos turísticos asociados');

        $this->assertModelExists($atractivo);
    });

    it('returns 409 when the route has trips', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $viaje->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene viajes asignados');

        $this->assertModelExists($viaje->ruta);
    });

    it('returns 409 when the route has fares', function () {
        $tarifa = Tarifa::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.eliminar'])->create())
            ->deleteJson(route('rutas.destroy', $tarifa->ruta))
            ->assertConflict()
            ->assertJsonPath('mensaje', 'La ruta tiene tarifas asociadas');

        $this->assertModelExists($tarifa->ruta);
    });

    it('returns 403 without the rutas.eliminar permission', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->deleteJson(route('rutas.destroy', $ruta))
            ->assertForbidden();

        $this->assertModelExists($ruta);
    });
});

describe('inertia views', function () {
    it('renders rutas/Index with permissions of the user', function () {
        $ruta = RutaFerroviaria::factory()->create();
        Viaje::factory()->for($ruta, 'ruta')->create();

        $this->actingAs(Usuario::factory()->conPermisos(['rutas.crear'])->create())
            ->get(route('rutas.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('rutas/Index')
                ->where('rutas.0.viajes_count', 1)
                ->where('permisos.crear', true)
                ->where('permisos.editar', false));
    });

    it('renders rutas/Show with attractions and upcoming trips', function () {
        $ruta = RutaFerroviaria::factory()->create();
        AtractivoTuristico::factory()->for($ruta, 'ruta')->autorizado()->create();

        $this->actingAs(Usuario::factory()->create())
            ->get(route('rutas.show', $ruta))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('rutas/Show')
                ->where('ruta.id_ruta', $ruta->id_ruta)
                ->has('ruta.atractivos', 1));
    });

    it('redirects back after creating and updating via browser forms', function () {
        $admin = Usuario::factory()->administrador()->create();
        $datos = [
            'codigo_ruta' => 'R-01',
            'nombre' => 'Ruta uno',
            'paradas' => Estacion::factory()->count(2)->create()->modelKeys(),
            'distancia_km' => 120,
        ];

        $this->actingAs($admin)->from(route('rutas.index'))
            ->post(route('rutas.store'), $datos)
            ->assertRedirect(route('rutas.index'));

        $ruta = RutaFerroviaria::where('codigo_ruta', 'R-01')->sole();

        $this->actingAs($admin)->from(route('rutas.index'))
            ->put(route('rutas.update', $ruta), ['nombre' => 'Ruta dos'])
            ->assertRedirect(route('rutas.index'));

        expect($ruta->fresh()->nombre)->toBe('Ruta dos');
    });

    it('keeps the route and redirects back when deleting one with trips via browser form', function () {
        $viaje = Viaje::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->from(route('rutas.index'))
            ->delete(route('rutas.destroy', $viaje->ruta))
            ->assertRedirect(route('rutas.index'));

        $this->assertModelExists($viaje->ruta);
    });

    it('redirects to rutas.index after deleting via browser form', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->administrador()->create())
            ->delete(route('rutas.destroy', $ruta))
            ->assertRedirect(route('rutas.index'));

        $this->assertModelMissing($ruta);
    });
});
