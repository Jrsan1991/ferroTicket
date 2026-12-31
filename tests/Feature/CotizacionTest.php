<?php

use App\Models\ReglaDescuento;
use App\Models\RutaFerroviaria;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Viaje;
use Database\Seeders\ReglaDescuentoSeeder;

beforeEach(function () {
    $this->ruta = RutaFerroviaria::factory()->create();
});

it('applies the discount to the adult fare rounding half up to two decimals', function (string $base, string $porcentaje, string $esperado) {
    Tarifa::factory()->for($this->ruta, 'ruta')->create(['precio' => $base]);
    ReglaDescuento::factory()->create(['porcentaje' => $porcentaje]);

    expect(Tarifa::cotizar($this->ruta->id_ruta, 'Nino', now()))
        ->precio->toBe($esperado)
        ->porcentaje->toBe(number_format((float) $porcentaje, 2, '.', ''))
        ->precio_base->toBe($base);
})->with([
    'half of an even price' => ['10.00', '50', '5.00'],
    'half a cent goes up' => ['5.01', '50', '2.51'],
    'a float trap' => ['1.15', '10', '1.04'],
    'a third' => ['10.00', '33.33', '6.67'],
    'no discount' => ['7.35', '0', '7.35'],
    'free' => ['7.35', '100', '0.00'],
    'a large amount' => ['99999999.99', '50', '50000000.00'],
]);

it('charges the cheaper of the own fare and the discounted base', function (string $propia, string $esperado, string $porcentaje) {
    Tarifa::factory()->for($this->ruta, 'ruta')->create(['precio' => 10]);
    Tarifa::factory()->for($this->ruta, 'ruta')->paraTipo('Nino')->create(['precio' => $propia]);
    ReglaDescuento::factory()->create(['porcentaje' => 50]);

    expect(Tarifa::cotizar($this->ruta->id_ruta, 'Nino', now()))
        ->precio->toBe($esperado)
        ->porcentaje->toBe($porcentaje);
})->with([
    'own fare cheaper' => ['3.00', '3.00', '0.00'],
    'discount cheaper' => ['8.00', '5.00', '50.00'],
]);

it('ignores rules that are not in force on the travel date', function () {
    Tarifa::factory()->for($this->ruta, 'ruta')->create(['precio' => 10]);
    ReglaDescuento::factory()->create(['fecha_fin_vigencia' => now()->addDays(3)->toDateString()]);

    expect(Tarifa::cotizar($this->ruta->id_ruta, 'Nino', now()))->precio->toBe('5.00')
        ->and(Tarifa::cotizar($this->ruta->id_ruta, 'Nino', now()->addWeek()))->toBeNull();
});

it('judges validity by the calendar day in Ecuador', function () {
    Tarifa::factory()->for($this->ruta, 'ruta')->create([
        'precio' => 10,
        'fecha_inicio_vigencia' => '2026-01-01',
        'fecha_fin_vigencia' => '2027-01-10',
    ]);

    // 03:00 UTC del día 11 todavía es el día 10 en Guayaquil.
    expect(Tarifa::cotizar($this->ruta->id_ruta, 'Adulto', now()->setDateTime(2027, 1, 11, 3, 0)))->not->toBeNull()
        ->and(Tarifa::cotizar($this->ruta->id_ruta, 'Adulto', now()->setDateTime(2027, 1, 11, 6, 0)))->toBeNull();
});

describe('quote endpoint', function () {
    it('returns every category with its price and the total', function () {
        Tarifa::factory()->for($this->ruta, 'ruta')->create(['precio' => '3.35']);
        $this->seed(ReglaDescuentoSeeder::class);

        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('tarifas.cotizar', [
                'id_ruta' => $this->ruta->id_ruta,
                'fecha' => now()->addWeek()->toDateString(),
                'cantidades' => ['Adulto' => 2, 'Tercera edad' => 1],
            ]))
            ->assertOk()
            ->assertJsonCount(count(Tarifa::TIPOS_PASAJERO), 'categorias')
            ->assertJsonPath('categorias.2.tipo_pasajero', 'Tercera edad')
            ->assertJsonPath('categorias.2.precio', '1.68')
            ->assertJsonPath('categorias.2.subtotal', '1.68')
            ->assertJsonPath('categorias.2.requisito', 'Desde los 65 años: cédula de identidad')
            ->assertJsonPath('total', '8.38');
    });

    it('gives no total when a requested category has no fare', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('tarifas.cotizar', [
                'id_ruta' => $this->ruta->id_ruta,
                'fecha' => now()->toDateString(),
                'cantidades' => ['Adulto' => 1],
            ]))
            ->assertOk()
            ->assertJsonPath('categorias.0.precio', null)
            ->assertJsonPath('total', null);
    });

    it('returns 422 for an unknown category', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('tarifas.cotizar', [
                'id_ruta' => $this->ruta->id_ruta,
                'fecha' => now()->toDateString(),
                'cantidades' => ['Mascota' => 1],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cantidades');
    });
});

it('charges the discounted price when booking and records the percentage', function () {
    Tarifa::factory()->for($this->ruta, 'ruta')->create(['precio' => '10.01']);
    ReglaDescuento::factory()->create(['porcentaje' => 50]);
    $viaje = Viaje::factory()->for($this->ruta, 'ruta')->create();
    $pasajero = fn (string $identificacion, string $tipo): array => [
        'nombre' => 'Ana', 'apellido' => 'Paz', 'identificacion' => $identificacion, 'tipo_pasajero' => $tipo,
        'fecha_nacimiento' => now()->subYears($tipo === 'Nino' ? 8 : 30)->toDateString(),
    ];

    $this->actingAs(Usuario::factory()->create())
        ->postJson(route('reservas.store'), [
            'id_viaje' => $viaje->id_viaje,
            'pasajeros' => [$pasajero('1100000007', 'Adulto'), $pasajero('1100000015', 'Nino')],
        ])
        ->assertCreated()
        ->assertJsonPath('monto_total', '15.02')
        ->assertJsonPath('boletos.1.precio', '5.01')
        ->assertJsonPath('boletos.1.porcentaje_descuento', '50.00');
});

it('seeds one discount per category without overwriting existing rules', function () {
    ReglaDescuento::factory()->create(['porcentaje' => 30]);

    $this->seed(ReglaDescuentoSeeder::class);
    $this->seed(ReglaDescuentoSeeder::class);

    expect(ReglaDescuento::count())->toBe(count(ReglaDescuento::categorias()))
        ->and(ReglaDescuento::where('tipo_pasajero', 'Nino')->sole()->porcentaje)->toBe('30.00');
});
