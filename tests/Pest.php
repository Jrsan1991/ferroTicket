<?php

use App\Actions\Pagos\PasarelaSimulada;
use App\Models\Reserva;
use App\Models\Tarifa;
use App\Models\TransaccionPago;
use App\Models\Viaje;
use Database\Factories\PasajeroFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Caso de prueba
|--------------------------------------------------------------------------
|
| La clausura que proporcionas a tus funciones de prueba siempre está vinculada a una clase
| específica de caso de prueba de PHPUnit. Por defecto, esa clase es "PHPUnit\Framework\TestCase".
| Por supuesto, puedes cambiarla usando la función "pest()" para vincular diferentes clases o traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectativas
|--------------------------------------------------------------------------
|
| Al escribir pruebas, a menudo necesitas verificar que los valores cumplan ciertas condiciones.
| La función "expect()" te da acceso a un conjunto de métodos de expectativas que puedes usar
| para realizar distintas aserciones. Por supuesto, puedes extender la API de expectativas en cualquier momento.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Funciones
|--------------------------------------------------------------------------
|
| Aunque Pest es muy potente de fábrica, es posible que tengas código de pruebas específico
| de tu proyecto que no quieras repetir en cada archivo. Aquí también puedes exponer funciones
| auxiliares globales para reducir la cantidad de líneas de código en tus archivos de prueba.
|
*/

/**
 * Un viaje a la venta, con tarifa de adulto de 10,00 en su ruta.
 *
 * @param  array<string, mixed>  $atributos
 */
function viajeEnVenta(int $capacidad = 10, array $atributos = []): Viaje
{
    $viaje = Viaje::factory()->create([
        'capacidad_total' => $capacidad,
        'asientos_disponibles' => $capacidad,
        // Relativa al reloj de la prueba, que puede estar adelantado o congelado.
        'fecha_hora_salida' => now()->addDays(3),
        'fecha_hora_llegada' => null,
        ...$atributos,
    ]);
    Tarifa::factory()->for($viaje->ruta, 'ruta')->create(['precio' => 10]);

    return $viaje;
}

/**
 * Identificadores de los primeros asientos libres del viaje.
 *
 * @return array<int, int>
 */
function asientosLibres(Viaje $viaje, int $cantidad): array
{
    return $viaje->asientos()->where('estado', 'Libre')->orderBy('id_asiento')->limit($cantidad)->pluck('id_asiento')->all();
}

/**
 * Datos de formulario de un pasajero adulto con una cédula válida.
 *
 * @param  array<string, mixed>  $atributos
 * @return array<string, mixed>
 */
function datosPasajero(array $atributos = []): array
{
    return [
        'nombre' => 'Ana',
        'apellido' => 'Paz',
        'identificacion' => PasajeroFactory::cedula(),
        'tipo_pasajero' => 'Adulto',
        ...$atributos,
    ];
}

/**
 * Orden web pendiente de un invitado, creada por el mismo camino que una compra real.
 */
function ordenWebPendiente(Viaje $viaje, int $pasajeros = 1): Reserva
{
    test()->postJson(route('compra.bloquear', $viaje), ['asientos' => asientosLibres($viaje, $pasajeros)])->assertCreated();
    test()->postJson(route('compra.store', $viaje), [
        'pasajeros' => array_map(fn (): array => datosPasajero(), range(1, $pasajeros)),
        'contacto' => ['nombre' => 'Ana Paz', 'correo' => 'ana@example.com'],
        'acepta_politica' => true,
    ])->assertCreated();

    return Reserva::latest('id_reserva')->firstOrFail();
}

/**
 * Pide pagar en línea la orden de un invitado desde su enlace firmado.
 *
 * @param  array<string, string>  $fiscal
 * @param  array<string, mixed>  $extra
 */
function iniciarPago(Reserva $reserva, array $fiscal = ['tipo_identificacion' => 'ConsumidorFinal'], array $extra = []): TestResponse
{
    return test()->postJson($reserva->urlInvitado('ordenes.cobro'), ['fiscal' => $fiscal, ...$extra]);
}

/**
 * Entrega al webhook una notificación con las cabeceras indicadas, sin recodificar el cuerpo.
 *
 * @param  array<string, string>  $cabeceras
 */
function entregarAviso(string $cuerpo, array $cabeceras): TestResponse
{
    return test()->call('POST', route('webhooks.pagos'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_FIRMA' => $cabeceras[PasarelaSimulada::CABECERA_FIRMA],
        'HTTP_X_FIRMA_MARCA' => $cabeceras[PasarelaSimulada::CABECERA_MARCA],
    ], $cuerpo);
}

/**
 * La pasarela avisa el resultado de un cobro.
 */
function avisarPago(TransaccionPago $transaccion, string $estado): TestResponse
{
    ['cuerpo' => $cuerpo, 'cabeceras' => $cabeceras] = app(PasarelaSimulada::class)->firmar($transaccion, $estado);

    return entregarAviso($cuerpo, $cabeceras);
}

/**
 * El último correo aceptado por el transporte de pruebas cuyo asunto empieza así.
 */
function correoConAsunto(string $inicio): Email
{
    $correo = app('mailer')->getSymfonyTransport()->messages()
        ->map(fn (SentMessage $enviado) => $enviado->getOriginalMessage())
        ->last(fn (Email $mensaje) => str_starts_with((string) $mensaje->getSubject(), $inicio));

    expect($correo)->not->toBeNull("No se envió ningún correo «{$inicio}».");

    return $correo;
}

/**
 * Orden de un invitado ya pagada en línea.
 */
function ordenPagada(?Viaje $viaje = null): Reserva
{
    $reserva = ordenWebPendiente($viaje ?? viajeEnVenta());
    iniciarPago($reserva)->assertCreated();
    avisarPago(TransaccionPago::latest('id_transaccion')->firstOrFail(), 'Aprobada')->assertOk();

    return $reserva->refresh();
}
