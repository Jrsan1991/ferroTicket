<?php

use App\Actions\Boletos\FirmaBoleto;
use App\Models\Boleto;
use App\Models\RegistroAbordaje;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\ValidacionAbordaje;
use App\Models\Viaje;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Notification::fake();
    // Las 08:00 en Ecuador: las salidas del día todavía no han partido.
    $this->travelTo(CarbonImmutable::parse('2027-03-10 08:00', 'America/Guayaquil'));
});

function salidaDeHoy(string $hora = '10:00'): Viaje
{
    return viajeEnVenta(atributos: ['fecha_hora_salida' => CarbonImmutable::parse("2027-03-10 {$hora}", 'America/Guayaquil')->utc()]);
}

function boletoDe(Viaje $viaje): Boleto
{
    return Boleto::factory()->for(Reserva::factory()->for($viaje)->confirmada())->create()->refresh();
}

function personalDeControl(): Usuario
{
    return Usuario::factory()->conPermisos(['validaciones.registrar'])->create();
}

/**
 * Una lectura guardada en el dispositivo mientras no había red.
 *
 * @return array<string, mixed>
 */
function lecturaSinConexion(string $idLocal, string $lectura, int $haceMinutos): array
{
    return [
        'id_local' => $idLocal,
        'lectura' => $lectura,
        'estacion' => 'Ibarra',
        'momento' => now()->subMinutes($haceMinutos)->toIso8601String(),
    ];
}

/**
 * Comprueba la firma del padrón como lo hace el navegador: con la clave pública recibida.
 *
 * @param  array{contenido: string, firma: string, clave_publica: array{x: string, y: string}}  $padron
 */
function firmaDelPadronValida(array $padron): bool
{
    $bytes = fn (string $texto): string => (string) base64_decode(strtr($texto, '-_', '+/'));
    // SubjectPublicKeyInfo de prime256v1 con el punto sin comprimir.
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200')
        ."\x04".$bytes($padron['clave_publica']['x']).$bytes($padron['clave_publica']['y']);
    $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";

    $firma = $bytes($padron['firma']);
    $entero = function (string $numero): string {
        $numero = ltrim($numero, "\x00");
        $numero = ord($numero[0]) > 0x7F ? "\x00{$numero}" : $numero;

        return "\x02".chr(strlen($numero)).$numero;
    };
    $cuerpo = $entero(substr($firma, 0, 32)).$entero(substr($firma, 32));

    return openssl_verify($padron['contenido'], "\x30".chr(strlen($cuerpo)).$cuerpo, $pem, OPENSSL_ALGO_SHA256) === 1;
}

it('boards a ticket once and reports the second scan as already used', function () {
    $viaje = salidaDeHoy();
    $boleto = boletoDe($viaje);
    $control = personalDeControl();
    $this->actingAs($control);
    $escanear = fn () => $this->postJson(route('validaciones.store'), [
        'codigo_boleto' => FirmaBoleto::contenidoQr($boleto),
        'estacion' => 'Ibarra',
        'id_viaje' => $viaje->id_viaje,
    ]);

    $escanear()->assertCreated()
        ->assertJsonPath('veredicto', 'valido')
        ->assertJsonPath('boleto.pasajero.nombre', $boleto->pasajero->nombre);
    $escanear()->assertCreated()->assertJsonPath('veredicto', 'usado');

    expect(RegistroAbordaje::sole()->only(['id_boleto', 'id_viaje', 'id_usuario', 'estacion', 'origen']))->toEqual([
        'id_boleto' => $boleto->id_boleto,
        'id_viaje' => $viaje->id_viaje,
        'id_usuario' => $control->id_usuario,
        'estacion' => 'Ibarra',
        'origen' => RegistroAbordaje::EN_LINEA,
    ])->and(ValidacionAbordaje::count())->toBe(2);
});

it('does not let the database register two boardings of one ticket', function () {
    $boleto = boletoDe(salidaDeHoy());
    $registro = [
        'id_boleto' => $boleto->id_boleto,
        'id_viaje' => $boleto->id_viaje,
        'estacion' => 'Ibarra',
        'fecha_hora_abordaje' => now(),
    ];
    RegistroAbordaje::create($registro);

    expect(fn () => RegistroAbordaje::create($registro))->toThrow(QueryException::class);
});

it('rejects a ticket of another departure of the same day without using it up', function () {
    $boleto = boletoDe(salidaDeHoy('14:00'));
    $manana = salidaDeHoy('10:00');

    $this->actingAs(personalDeControl())
        ->postJson(route('validaciones.store'), [
            'codigo_boleto' => FirmaBoleto::contenidoQr($boleto),
            'estacion' => 'Ibarra',
            'id_viaje' => $manana->id_viaje,
        ])
        ->assertCreated()
        ->assertJsonPath('veredicto', 'invalido')
        ->assertJsonPath('observacion', 'El boleto es de otro horario: 2027-03-10 14:00.');

    expect($boleto->refresh()->estado_boleto)->toBe('Emitido')->and(RegistroAbordaje::count())->toBe(0);
});

it('records a reading only once when the scanner repeats it', function () {
    $boleto = boletoDe(salidaDeHoy());
    $this->actingAs(personalDeControl());
    $escanear = fn () => $this->postJson(route('validaciones.store'), [
        'codigo_boleto' => FirmaBoleto::contenidoQr($boleto),
        'estacion' => 'Ibarra',
        'id_local' => 'lectura-1',
    ]);

    $escanear()->assertCreated()->assertJsonPath('veredicto', 'valido');
    $escanear()->assertCreated()->assertJsonPath('veredicto', 'valido');

    expect(ValidacionAbordaje::count())->toBe(1);
});

it('gives the scanner a signed manifest of the departure without secrets or full documents', function () {
    $viaje = salidaDeHoy();
    $boleto = boletoDe($viaje);
    $otroHorario = boletoDe(salidaDeHoy('14:00'));

    $respuesta = $this->actingAs(personalDeControl())
        ->getJson(route('abordaje.padron', $viaje))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');
    $contenido = json_decode($respuesta->json('contenido'), true);

    expect(array_column($contenido['boletos'], 'codigo'))->toBe([$boleto->codigo_boleto])
        ->and($contenido['boletos'][0]['huella'])->toBe(hash('sha256', FirmaBoleto::contenidoQr($boleto)))
        ->and($contenido['boletos'][0]['estado'])->toBe('Emitido')
        ->and($contenido['viaje']['id_viaje'])->toBe($viaje->id_viaje)
        ->and($respuesta->json('contenido'))->not->toContain($boleto->firma)
        ->not->toContain($boleto->pasajero->identificacion)
        ->not->toContain($otroHorario->codigo_boleto)
        ->and($respuesta->json('clave_publica'))->toHaveKeys(['kty', 'crv', 'x', 'y'])->not->toHaveKey('d')
        ->and(firmaDelPadronValida($respuesta->json()))->toBeTrue();

    $alterado = $respuesta->json();
    $alterado['contenido'] = str_replace('"Emitido"', '"Usado"', $alterado['contenido']);

    expect(firmaDelPadronValida($alterado))->toBeFalse();
});

it('reconciles the readings taken offline, reporting conflicts and never repeating them', function () {
    $viaje = salidaDeHoy();
    $libre = boletoDe($viaje);
    $yaAbordado = boletoDe($viaje);
    $this->actingAs(personalDeControl());
    // Mientras el dispositivo no tenía red, otro validador embarcó este boleto.
    $this->postJson(route('validaciones.store'), ['codigo_boleto' => $yaAbordado->codigo_boleto, 'estacion' => 'Otavalo'])
        ->assertCreated();

    $lecturas = [
        lecturaSinConexion('l-1', FirmaBoleto::contenidoQr($libre), 30),
        lecturaSinConexion('l-2', FirmaBoleto::contenidoQr($yaAbordado), 20),
        lecturaSinConexion('l-3', 'FT1.falso.'.$viaje->id_viaje.'.firma', 10),
        lecturaSinConexion('l-4', $libre->codigo_boleto, 5),
    ];
    $sincronizar = fn () => $this->postJson(route('abordaje.sincronizar'), ['id_dispositivo' => 'anden-1', 'abordajes' => $lecturas])
        ->assertOk();

    $sincronizar()
        ->assertJsonPath('resultados.*.id_local', ['l-1', 'l-2', 'l-3', 'l-4'])
        ->assertJsonPath('resultados.*.resultado', ['registrado', 'duplicado', 'rechazado', 'duplicado']);
    $sincronizar()->assertJsonPath('resultados.*.resultado', ['ya_sincronizado', 'ya_sincronizado', 'rechazado', 'ya_sincronizado']);

    $abordaje = RegistroAbordaje::where('id_boleto', $libre->id_boleto)->sole();

    expect(RegistroAbordaje::count())->toBe(2)
        ->and(ValidacionAbordaje::count())->toBe(4)
        ->and($abordaje->origen)->toBe(RegistroAbordaje::SIN_CONEXION)
        ->and($abordaje->id_dispositivo)->toBe('anden-1')
        ->and($abordaje->fecha_hora_abordaje->toIso8601String())->toBe($lecturas[0]['momento'])
        ->and($abordaje->sincronizado_en->toIso8601String())->toBe(now()->toIso8601String());
});

it('judges an offline reading by when it was taken, not by when it arrives', function () {
    $boleto = boletoDe(salidaDeHoy());
    $lectura = lecturaSinConexion('l-1', FirmaBoleto::contenidoQr($boleto), 0);
    $this->travel(2)->days();

    $this->actingAs(personalDeControl())
        ->postJson(route('abordaje.sincronizar'), ['id_dispositivo' => 'anden-1', 'abordajes' => [$lectura]])
        ->assertOk()
        ->assertJsonPath('resultados.0.resultado', 'registrado');
});

it('reserves the scanner, its manifest and the sync for who validates tickets', function () {
    $viaje = salidaDeHoy();
    $this->actingAs(Usuario::factory()->conPermisos(['validaciones.ver'])->create());

    $this->get(route('abordaje.escaner'))->assertForbidden();
    $this->getJson(route('abordaje.padron', $viaje))->assertForbidden();
    $this->postJson(route('abordaje.sincronizar'), ['id_dispositivo' => 'x', 'abordajes' => []])->assertForbidden();
});

it('opens the scanner with the departures of the day and their stations', function () {
    $hoy = salidaDeHoy();
    viajeEnVenta();

    $this->actingAs(personalDeControl())
        ->get(route('abordaje.escaner'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('abordaje/Escaner', false)
            ->has('viajes', 1)
            ->where('viajes.0.id_viaje', $hoy->id_viaje)
            ->where('viajes.0.estaciones.0', $hoy->ruta->estacion_origen));
});
