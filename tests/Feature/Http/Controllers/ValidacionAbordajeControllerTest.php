<?php

use App\Models\Boleto;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use App\Models\Viaje;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->travelTo(now()->setTime(8, 0));
});

it('returns 401 when a guest requests the boarding validations', function () {
    $this->getJson(route('validaciones.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the validations with the validaciones.ver permission', function () {
        ValidacionAbordaje::factory()->count(2)->create();

        $this->actingAs(Usuario::factory()->conPermisos(['validaciones.ver'])->create())
            ->getJson(route('validaciones.index'))
            ->assertOk()
            ->assertJsonCount(2);
    });

    it('returns 403 without the validaciones.ver permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('validaciones.index'))
            ->assertForbidden();
    });
});

describe('store', function () {
    it('approves an issued ticket for a trip departing today and marks it as used', function () {
        $viaje = Viaje::factory()->create(['fecha_hora_salida' => now()->addHours(2), 'fecha_hora_llegada' => now()->addHours(4)]);
        $boleto = Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create();
        $controlador = Usuario::factory()->conPermisos(['validaciones.registrar'])->create();

        $this->actingAs($controlador)
            ->postJson(route('validaciones.store'), ['codigo_boleto' => $boleto->codigo_boleto, 'estacion' => 'Ibarra'])
            ->assertCreated()
            ->assertJsonPath('resultado', 'Aprobado')
            ->assertJsonPath('id_usuario', $controlador->id_usuario);

        expect($boleto->fresh()->estado_boleto)->toBe('Usado');
    });

    it('records a rejection without changing a ticket that cannot board', function (Boleto $boleto, string $motivo) {
        $estado = $boleto->estado_boleto;

        $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create())
            ->postJson(route('validaciones.store'), ['codigo_boleto' => $boleto->codigo_boleto, 'estacion' => 'Ibarra'])
            ->assertCreated()
            ->assertJsonPath('resultado', 'Rechazado')
            ->assertJsonPath('observacion', $motivo);

        expect($boleto->fresh()->estado_boleto)->toBe($estado);
    })->with([
        'already used' => [
            fn () => Boleto::factory()->for(Reserva::factory()->for(Viaje::factory()->state(['fecha_hora_salida' => now()->addHour()]))->confirmada())->usado()->create(),
            'El boleto está en estado Usado.',
        ],
        'cancelled trip' => [
            fn () => Boleto::factory()->for(Reserva::factory()->for(Viaje::factory()->cancelado()->state(['fecha_hora_salida' => now()->addHour()]))->confirmada())->create(),
            'El viaje fue cancelado.',
        ],
        'another day' => [
            fn () => Boleto::factory()->for(Reserva::factory()->for(Viaje::factory()->state(['fecha_hora_salida' => now()->addDays(2)->setTime(9, 30)]))->confirmada())->create(),
            // La salida se guarda en UTC y se informa con la hora de Ecuador.
            'El boleto corresponde al viaje del '.now()->addDays(2)->format('Y-m-d').' 04:30.',
        ],
    ]);

    it('returns 422 when the ticket code does not exist', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create())
            ->postJson(route('validaciones.store'), ['codigo_boleto' => 'BOL-INEXISTENTE', 'estacion' => 'Ibarra'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['codigo_boleto' => 'El valor seleccionado en código de boleto no es válido.']);
    });

    it('returns 403 without the validaciones.registrar permission', function () {
        $boleto = Boleto::factory()->create();

        $this->actingAs(Usuario::factory()->create())
            ->postJson(route('validaciones.store'), ['codigo_boleto' => $boleto->codigo_boleto, 'estacion' => 'Ibarra'])
            ->assertForbidden();

        expect($boleto->fresh()->estado_boleto)->toBe('Emitido');
    });
});

describe('inertia views', function () {
    it('renders validaciones/Index with the registration ability', function () {
        ValidacionAbordaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['validaciones.ver', 'validaciones.registrar'])->create())
            ->get(route('validaciones.index'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('validaciones/Index')
                ->has('validaciones', 1)
                ->where('puedeRegistrar', true));
    });

    it('renders validaciones/Show', function () {
        $validacion = ValidacionAbordaje::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['validaciones.ver'])->create())
            ->get(route('validaciones.show', $validacion))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('validaciones/Show')
                ->where('validacion.id_validacion', $validacion->id_validacion));
    });

    it('redirects back after approving and after rejecting a scan via browser form', function () {
        $viaje = Viaje::factory()->create(['fecha_hora_salida' => now()->addHour()]);
        $boleto = Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create();
        $controlador = Usuario::factory()->conPermisos(['validaciones.registrar'])->create();
        $datos = ['codigo_boleto' => $boleto->codigo_boleto, 'estacion' => 'Quito'];

        $this->actingAs($controlador)->from(route('validaciones.index'))
            ->post(route('validaciones.store'), $datos)
            ->assertRedirect(route('validaciones.index'));

        expect($boleto->fresh()->estado_boleto)->toBe('Usado');

        $this->actingAs($controlador)->from(route('validaciones.index'))
            ->post(route('validaciones.store'), $datos)
            ->assertRedirect(route('validaciones.index'));

        expect(ValidacionAbordaje::pluck('resultado')->all())->toBe(['Aprobado', 'Rechazado']);
    });
});
