<?php

use App\Models\BitacoraAuditoria;
use App\Models\Frecuencia;
use App\Models\Reserva;
use App\Models\RutaFerroviaria;
use App\Models\Usuario;
use App\Models\Viaje;

beforeEach(function () {
    // Jueves 31 de diciembre de 2026 a las 07:00 en Ecuador.
    $this->travelTo('2026-12-31 12:00:00');
});

/**
 * Datos válidos de una frecuencia para los lunes y viernes de dos semanas.
 *
 * @return array<string, mixed>
 */
function datosFrecuencia(RutaFerroviaria $ruta, array $cambios = []): array
{
    return [
        'id_ruta' => $ruta->id_ruta,
        'convoy' => 'Convoy 1',
        'hora_salida' => '09:30',
        'duracion_minutos' => 90,
        'dias_semana' => [5, 1],
        'fecha_inicio' => '2027-01-04',
        'fecha_fin' => '2027-01-17',
        'capacidad_total' => 40,
        'precio_base' => 12.5,
        ...$cambios,
    ];
}

it('returns 401 when a guest programs a frequency', function () {
    $this->postJson(route('frecuencias.store'), [])->assertUnauthorized();
});

describe('store', function () {
    it('creates one trip per chosen weekday at the local departure time', function () {
        $ruta = RutaFerroviaria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('frecuencias.store'), datosFrecuencia($ruta))
            ->assertCreated()
            ->assertJsonPath('viajes_creados', 4)
            ->assertJsonPath('dias_semana', [1, 5]);

        $viajes = Viaje::orderBy('fecha_hora_salida')->get();

        // 09:30 en Guayaquil son las 14:30 UTC.
        expect($viajes->map(fn (Viaje $viaje) => $viaje->fecha_hora_salida->toDateTimeString())->all())
            ->toBe(['2027-01-04 14:30:00', '2027-01-08 14:30:00', '2027-01-11 14:30:00', '2027-01-15 14:30:00'])
            ->and($viajes->first())
            ->fecha_hora_llegada->toDateTimeString()->toBe('2027-01-04 16:00:00')
            ->asientos_disponibles->toBe(40)
            ->estado_viaje->toBe('Programado')
            ->id_frecuencia->toBe(Frecuencia::sole()->id_frecuencia)
            ->and(BitacoraAuditoria::where('entidad', 'Frecuencia')->count())->toBe(1);
    });

    it('rejects the whole frequency when one departure overlaps another trip of the convoy', function () {
        $ruta = RutaFerroviaria::factory()->create();
        Viaje::factory()->create([
            'convoy' => 'Convoy 1',
            'fecha_hora_salida' => '2027-01-08 15:00:00',
            'fecha_hora_llegada' => '2027-01-08 17:00:00',
        ]);

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('frecuencias.store'), datosFrecuencia($ruta, ['convoy' => '  convoy 1 ']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hora_salida' => 'Convoy 1 ya está ocupado en: 08/01/2027 09:30.']);

        expect(Viaje::count())->toBe(1)
            ->and(Frecuencia::count())->toBe(0);
    });

    it('lets another convoy run at the same time', function () {
        $ruta = RutaFerroviaria::factory()->create();
        $datos = datosFrecuencia($ruta);
        $usuario = Usuario::factory()->conPermisos(['viajes.crear'])->create();

        $this->actingAs($usuario)->postJson(route('frecuencias.store'), $datos)->assertCreated();
        $this->actingAs($usuario)->postJson(route('frecuencias.store'), [...$datos, 'convoy' => 'Convoy 2'])->assertCreated();

        expect(Viaje::count())->toBe(8);
    });

    it('does not repeat an identical frequency', function () {
        $datos = datosFrecuencia(RutaFerroviaria::factory()->create());
        $usuario = Usuario::factory()->conPermisos(['viajes.crear'])->create();

        $this->actingAs($usuario)->postJson(route('frecuencias.store'), $datos)->assertCreated();
        $this->actingAs($usuario)->postJson(route('frecuencias.store'), $datos)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hora_salida' => '04/01/2027 09:30, 08/01/2027 09:30, 11/01/2027 09:30 y 1 más.']);

        expect(Viaje::count())->toBe(4);
    });

    it('returns 422 for invalid schedules', function (array $cambios, string $campo) {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('frecuencias.store'), datosFrecuencia(RutaFerroviaria::factory()->create(), $cambios))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($campo);

        expect(Viaje::count())->toBe(0);
    })->with([
        'a start date in the past' => [['fecha_inicio' => '2026-12-30'], 'fecha_inicio'],
        'an end before the start' => [['fecha_fin' => '2027-01-01'], 'fecha_fin'],
        'more than 92 days' => [['fecha_fin' => '2027-04-10'], 'fecha_fin'],
        'no matching weekday' => [['dias_semana' => [3], 'fecha_fin' => '2027-01-05'], 'fecha_fin'],
        'a repeated weekday' => [['dias_semana' => [1, 1]], 'dias_semana.0'],
        'a badly formed time' => [['hora_salida' => '25:00'], 'hora_salida'],
    ]);

    it('returns 422 when the route is inactive', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->postJson(route('frecuencias.store'), datosFrecuencia(RutaFerroviaria::factory()->inactiva()->create()))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_ruta');
    });

    it('returns 403 without the viajes.crear permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('frecuencias.store'), [])
            ->assertForbidden();
    });
});

describe('destroy', function () {
    it('removes the future trips without reservations and keeps the booked ones', function () {
        $frecuencia = Frecuencia::factory()->create();
        [$libre, $reservado] = Viaje::factory()->count(2)->for($frecuencia, 'frecuencia')->create()->all();
        Reserva::factory()->for($reservado, 'viaje')->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.eliminar'])->create())
            ->deleteJson(route('frecuencias.destroy', $frecuencia))
            ->assertOk()
            ->assertJsonPath('eliminados', 1)
            ->assertJsonPath('conservados', 1);

        $this->assertModelMissing($libre);
        $this->assertModelMissing($frecuencia);
        expect($reservado->fresh()->id_frecuencia)->toBeNull();
    });

    it('returns 403 without the viajes.eliminar permission', function () {
        $frecuencia = Frecuencia::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['viajes.crear'])->create())
            ->deleteJson(route('frecuencias.destroy', $frecuencia))
            ->assertForbidden();

        $this->assertModelExists($frecuencia);
    });
});
