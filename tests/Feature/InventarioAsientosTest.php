<?php

use App\Models\Boleto;
use App\Models\InventarioAsiento;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;

/**
 * Cuenta los asientos del viaje en cada estado.
 *
 * @return array<string, int>
 */
function ocupacion(Viaje $viaje): array
{
    $porEstado = $viaje->asientos()->pluck('estado')->countBy();

    return [
        'Libre' => $porEstado->get('Libre', 0),
        'Reservado' => $porEstado->get('Reservado', 0),
        'Vendido' => $porEstado->get('Vendido', 0),
    ];
}

it('generates wagons of forty seats for a new trip', function () {
    $viaje = Viaje::factory()->create(['capacidad_total' => 90, 'asientos_disponibles' => 90]);

    expect($viaje->vagones()->pluck('capacidad', 'numero')->all())->toBe([1 => 40, 2 => 40, 3 => 10])
        ->and(ocupacion($viaje))->toBe(['Libre' => 90, 'Reservado' => 0, 'Vendido' => 0]);
});

it('holds the seats that are not offered for sale', function () {
    $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 7]);

    expect(ocupacion($viaje))->toBe(['Libre' => 7, 'Reservado' => 3, 'Vendido' => 0])
        ->and($viaje->fresh()->asientos_disponibles)->toBe(7);
});

it('moves seats from free to reserved to sold and back as a booking advances', function () {
    $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
    Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['precio' => 10]);
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)->postJson(route('reservas.store'), [
        'id_viaje' => $viaje->id_viaje,
        'pasajeros' => [['nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => '1710034065', 'tipo_pasajero' => 'Adulto']],
    ])->assertCreated();

    $reserva = Reserva::sole();
    expect(ocupacion($viaje))->toBe(['Libre' => 9, 'Reservado' => 1, 'Vendido' => 0])
        ->and($viaje->asientos()->whereNotNull('id_boleto')->sole()->id_boleto)->toBe($reserva->boletos()->sole()->id_boleto);

    Pago::factory()->for($reserva, 'reserva')->create(['monto' => 10, 'estado_pago' => 'Pendiente'])->aprobar();
    expect(ocupacion($viaje))->toBe(['Libre' => 9, 'Reservado' => 0, 'Vendido' => 1]);

    $reserva->fresh()->cancelar();
    expect(ocupacion($viaje))->toBe(['Libre' => 10, 'Reservado' => 0, 'Vendido' => 0])
        ->and($viaje->fresh()->asientos_disponibles)->toBe(10);
});

it('frees the seat of a cancelled ticket', function () {
    $viaje = Viaje::factory()->create(['capacidad_total' => 10, 'asientos_disponibles' => 10]);
    $boleto = Boleto::factory()->for(Reserva::factory()->confirmada()->for($viaje, 'viaje'), 'reserva')->create();

    $boleto->anular();

    expect(ocupacion($viaje))->toBe(['Libre' => 10, 'Reservado' => 0, 'Vendido' => 0]);
});

describe('capacity changes from the trip form', function () {
    beforeEach(function () {
        $this->viaje = Viaje::factory()->create(['capacidad_total' => 50, 'asientos_disponibles' => 50]);
        $reserva = Reserva::factory()->confirmada()->for($this->viaje, 'viaje')->create();
        Boleto::factory()->count(3)->for($reserva, 'reserva')->create();
        $this->editor = Usuario::factory()->conPermisos(['viajes.editar'])->create();
    });

    it('refuses to reduce the capacity below the issued tickets', function () {
        $this->actingAs($this->editor)
            ->patchJson(route('viajes.update', $this->viaje), ['capacidad_total' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['capacidad_total' => 'No se puede reducir el aforo por debajo de 3 cupos ya comprometidos.']);

        expect($this->viaje->fresh())->capacidad_total->toBe(50)
            ->and($this->viaje->asientos()->count())->toBe(50);
    });

    it('shrinks and grows the inventory', function (int $capacidad, array $vagones) {
        $this->actingAs($this->editor)
            ->patchJson(route('viajes.update', $this->viaje), ['capacidad_total' => $capacidad])
            ->assertOk()
            ->assertJsonPath('capacidad_total', $capacidad)
            ->assertJsonPath('asientos_disponibles', $capacidad - 3);

        expect($this->viaje->vagones()->pluck('capacidad', 'numero')->all())->toBe($vagones)
            ->and($this->viaje->asientos()->where('estado', InventarioAsiento::VENDIDO)->count())->toBe(3);
    })->with([
        'down to the sold seats' => [3, [1 => 3]],
        'down to one wagon' => [40, [1 => 40]],
        'up with a new wagon' => [95, [1 => 40, 2 => 40, 3 => 15]],
    ]);

    it('refuses to offer more seats than the unsold ones', function () {
        $this->actingAs($this->editor)
            ->patchJson(route('viajes.update', $this->viaje), ['asientos_disponibles' => 48])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['asientos_disponibles' => 'No pueden quedar más de 47 asientos disponibles: hay 3 cupos ya comprometidos.']);
    });
});
