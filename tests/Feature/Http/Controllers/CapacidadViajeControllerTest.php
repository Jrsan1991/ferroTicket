<?php

use App\Models\BitacoraAuditoria;
use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->viaje = Viaje::factory()->create(['capacidad_total' => 50, 'asientos_disponibles' => 50]);
    $this->editor = Usuario::factory()->conPermisos(['viajes.editar'])->create();
});

/**
 * Vende boletos del viaje; ocupan los primeros asientos libres.
 */
function venderBoletos(Viaje $viaje, int $cantidad): void
{
    $reserva = Reserva::factory()->confirmada()->for($viaje, 'viaje')->create();
    Boleto::factory()->count($cantidad)->for($reserva, 'reserva')->create();
}

it('returns 401 when a guest requests the wagons', function () {
    $this->getJson(route('viajes.vagones.show', $this->viaje))->assertUnauthorized();
});

it('returns 403 without the viajes.editar permission', function () {
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)->getJson(route('viajes.vagones.show', $this->viaje))->assertForbidden();
    $this->actingAs($usuario)->putJson(route('viajes.vagones.update', $this->viaje), [])->assertForbidden();
});

it('shows total, free and sold seats per wagon', function () {
    venderBoletos($this->viaje, 2);

    $this->actingAs($this->editor)
        ->get(route('viajes.vagones.show', $this->viaje))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('viajes/Vagones')
            ->has('vagones', 2)
            ->where('vagones.0.capacidad', 40)
            ->where('vagones.0.vendidos', 2)
            ->where('vagones.0.libres', 38)
            ->where('vagones.1.capacidad', 10)
            ->has('vagones.0.asientos', 40));
});

it('reconfigures the wagons and keeps the counter in step', function () {
    $this->actingAs($this->editor)
        ->putJson(route('viajes.vagones.update', $this->viaje), ['vagones' => [
            ['numero' => 1, 'capacidad' => 30],
            ['numero' => 2, 'capacidad' => 30],
            ['numero' => 3, 'capacidad' => 20],
        ]])
        ->assertOk()
        ->assertJsonCount(3);

    expect($this->viaje->fresh())
        ->capacidad_total->toBe(80)
        ->asientos_disponibles->toBe(80)
        ->and($this->viaje->asientos()->count())->toBe(80)
        ->and(BitacoraAuditoria::where('entidad', 'Viaje')->count())->toBe(1);
});

it('returns 422 when a wagon would not hold its issued tickets', function (array $vagones) {
    venderBoletos($this->viaje, 3);

    $this->actingAs($this->editor)
        ->putJson(route('viajes.vagones.update', $this->viaje), ['vagones' => $vagones])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['vagones' => 'No se puede reducir el aforo: el vagón 1 tiene 3 cupos ya comprometidos.']);

    expect($this->viaje->fresh())->capacidad_total->toBe(50)->asientos_disponibles->toBe(47);
})->with([
    'shrinking it' => [[['numero' => 1, 'capacidad' => 2], ['numero' => 2, 'capacidad' => 40]]],
    'removing it' => [[['numero' => 2, 'capacidad' => 40]]],
]);

it('returns 422 for a wagon outside the limits', function () {
    $this->actingAs($this->editor)
        ->putJson(route('viajes.vagones.update', $this->viaje), ['vagones' => [['numero' => 1, 'capacidad' => 101]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('vagones.0.capacidad');
});
