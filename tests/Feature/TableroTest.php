<?php

use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\Usuario;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    // Miércoles 10 de marzo de 2027, 08:00 en Ecuador.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 08:00', 'America/Guayaquil'));
    $this->gestor = Usuario::factory()->conPermisos(['reportes.ver'])->create();
});

/**
 * Las cifras del tablero tal como las recibe la pantalla.
 *
 * @return array<string, mixed>
 */
function tablero(?string $periodo = null): array
{
    $tablero = test()->actingAs(test()->gestor)
        ->get(route('dashboard', $periodo === null ? [] : ['periodo' => $periodo]))
        ->assertOk()
        ->inertiaProps('tablero');

    return $tablero;
}

/**
 * Una salida de hoy a las 10:00, con una orden pagada por la web y dos pasajeros en taquilla.
 */
function ventasDeHoy(): array
{
    $viaje = viajeEnVenta(atributos: ['fecha_hora_salida' => CarbonImmutable::parse('2027-03-10 10:00', 'America/Guayaquil')->utc()]);
    ordenPagada($viaje);
    venderPasajeros($viaje, [datosPasajero(), datosPasajero()]);

    return [$viaje, Boleto::orderBy('id_boleto')->get()];
}

it('shows the same figures as the report for the same days', function () {
    ventasDeHoy();

    $kpis = tablero('hoy')['kpis'];
    $reporte = $this->getJson(route('reportes.index', ['desde' => '2027-03-10', 'hasta' => '2027-03-10']))->assertOk()->json();

    expect($kpis)->toMatchArray([
        'ordenes' => 2,
        'boletos' => 3,
        'ingresos_brutos' => '30.00',
        'ingreso_neto' => '30.00',
        'ocupacion_porcentaje' => 30.0,
        'abordados' => 0,
    ])
        ->and($kpis['ordenes'])->toBe($reporte['resumen']['ordenes'])
        ->and($kpis['boletos'])->toBe($reporte['resumen']['boletos'])
        ->and($kpis['ingreso_neto'])->toBe($reporte['resumen']['ingreso_neto'])
        ->and($kpis['ocupacion_porcentaje'])->toEqual($reporte['ocupacion']['totales']['porcentaje']);
});

it('breaks the sales down by day, route, channel, occupancy and origin', function () {
    [$viaje] = ventasDeHoy();

    $tablero = tablero('7d');
    $canales = collect($tablero['canales'])->pluck('boletos', 'etiqueta');

    expect($tablero['desde'])->toBe('2027-03-04')
        ->and($tablero['serie'])->toHaveCount(7)
        ->and($tablero['serie'][6])->toMatchArray(['clave' => '2027-03-10', 'boletos' => 3, 'ingreso_neto' => '30.00'])
        ->and($tablero['serie'][0])->toMatchArray(['clave' => '2027-03-04', 'boletos' => 0, 'ingreso_neto' => '0.00'])
        ->and($canales->all())->toMatchArray(['Web' => 1, 'Taquilla' => 2])
        ->and($tablero['rutas'][0])->toMatchArray(['etiqueta' => $viaje->ruta->nombre, 'boletos' => 3])
        ->and($tablero['ocupacion'][0])->toMatchArray(['ruta' => $viaje->ruta->nombre, 'capacidad' => 10, 'boletos' => 3])
        ->and(array_sum(array_column($tablero['procedencia'], 'boletos')))->toBe(3);
});

it('groups a whole year by months', function () {
    ventasDeHoy();

    $serie = tablero('anio')['serie'];

    expect(array_column($serie, 'clave'))->toBe(['2027-01', '2027-02', '2027-03'])
        ->and($serie[2]['boletos'])->toBe(3);
});

it('counts a new sale and a new boarding at the next query', function () {
    [$viaje, $boletos] = ventasDeHoy();
    expect(tablero('hoy')['kpis'])->toMatchArray(['boletos' => 3, 'abordados' => 0]);

    venderPasajeros($viaje, [datosPasajero()]);
    $this->actingAs(Usuario::factory()->conPermisos(['validaciones.registrar'])->create())
        ->postJson(route('validaciones.store'), [
            'codigo_boleto' => FirmaBoleto::contenidoQr($boletos[0]),
            'estacion' => 'Ibarra',
            'id_viaje' => $viaje->id_viaje,
        ])
        ->assertCreated();

    expect(tablero('hoy')['kpis'])->toMatchArray(['boletos' => 4, 'ingresos_brutos' => '40.00', 'abordados' => 1]);
});

it('lets the screen ask again only for the dashboard figures', function () {
    ventasDeHoy();

    $this->actingAs($this->gestor)
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Dashboard')
            ->where('tablero.periodo', '30d')
            ->reloadOnly('tablero', fn (AssertableInertia $parcial) => $parcial
                ->has('tablero.kpis')
                ->missing('indicadores')
                ->missing('reservasRecientes')));
});

it('falls back to the default period when asked for an unknown one', function () {
    expect(tablero('siglo')['periodo'])->toBe('30d');
});

it('serves the same figures as JSON', function () {
    ventasDeHoy();

    $this->actingAs($this->gestor)
        ->getJson(route('dashboard', ['periodo' => 'hoy']))
        ->assertOk()
        ->assertJsonPath('periodo', 'hoy')
        ->assertJsonPath('kpis.boletos', 3)
        ->assertJsonPath('kpis.ingreso_neto', '30.00');
});

it('sends no dashboard figures to who cannot see reports', function () {
    $this->actingAs(Usuario::factory()->create())
        ->get(route('dashboard'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('tablero', null));

    $this->getJson(route('dashboard'))->assertForbidden();
});
