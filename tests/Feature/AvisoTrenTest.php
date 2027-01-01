<?php

use App\Actions\Avisos\DespacharAvisos;
use App\Models\NotificacionEnviada;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Viaje;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

/**
 * @return list<string>
 */
function adjuntosDe(Email $correo): array
{
    return collect($correo->getAttachments())
        ->reject(fn (DataPart $parte) => str_starts_with((string) $parte->getFilename(), 'qr-'))
        ->map(fn (DataPart $parte) => (string) $parte->getFilename())
        ->sort()
        ->values()
        ->all();
}

function servidorDeCorreoCaido(): void
{
    Mail::extend('caido', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('El servidor SMTP no responde.');
        }

        public function __toString(): string
        {
            return 'caido://';
        }
    });
    config(['mail.mailers.caido' => ['transport' => 'caido'], 'mail.default' => 'caido']);
}

it('emails each ticket with its QR and PDF once the order is paid, keeping the acknowledgement', function () {
    $reserva = ordenPagada();
    $boleto = $reserva->boletos()->sole();

    $envio = NotificacionEnviada::where('tipo', 'Boleto')->sole();
    $correo = correoConAsunto('Tus boletos');

    expect($envio->only(['estado', 'intentos', 'destinatario', 'ultimo_error', 'id_reserva']))->toEqual([
        'estado' => NotificacionEnviada::ENVIADO,
        'intentos' => 1,
        'destinatario' => 'ana@example.com',
        'ultimo_error' => null,
        'id_reserva' => $reserva->id_reserva,
    ])->and($envio->id_mensaje)->not->toBeNull()
        ->and($envio->enviado_en)->not->toBeNull()
        ->and($correo->getTo()[0]->getAddress())->toBe('ana@example.com')
        ->and($correo->getHtmlBody())->toContain($boleto->codigo_boleto, 'cid:', 'Tren de la Libertad', 'name="viewport"', '@media')
        ->and(adjuntosDe($correo))->toBe(["boleto-{$boleto->codigo_boleto}.pdf"]);
});

it('emails the authorised invoice with its PDF and XML', function () {
    $factura = ordenPagada()->factura()->sole();

    $envio = NotificacionEnviada::where('tipo', 'Factura')->sole();

    expect($envio->estado)->toBe(NotificacionEnviada::ENVIADO)
        ->and($envio->destinatario)->toBe($factura->correo)
        ->and(adjuntosDe(correoConAsunto('Tu factura')))->toBe([
            "factura-{$factura->numero()}.pdf",
            "factura-{$factura->numero()}.xml",
        ]);
});

it('sends the new QR after a change of date and a notice after voiding', function () {
    $viaje = viajeEnVenta();
    $destino = Viaje::factory()->create([
        'id_ruta' => $viaje->id_ruta,
        'fecha_hora_salida' => now()->addDays(5),
        'fecha_hora_llegada' => null,
    ]);
    $anterior = ordenPagada($viaje)->boletos()->sole();
    $this->actingAs(Usuario::factory()->conPermisos(['boletos.anular'])->create());

    $nuevo = $this->postJson(route('boletos.reprogramacion.store', $anterior), [
        'id_viaje' => $destino->id_viaje,
        'motivo' => 'Cambio de planes',
    ])->assertCreated()->json();

    $correo = correoConAsunto('Tu boleto cambió de fecha');
    expect($correo->getHtmlBody())->toContain($nuevo['codigo_boleto'], 'Cambio de planes')
        ->not->toContain($anterior->codigo_boleto)
        ->and(adjuntosDe($correo))->toBe(["boleto-{$nuevo['codigo_boleto']}.pdf"]);

    $this->patchJson(route('boletos.update', $nuevo['id_boleto']), ['estado_boleto' => 'Anulado', 'motivo' => 'Viajero enfermo'])
        ->assertOk();

    $correo = correoConAsunto('Tu boleto fue anulado');
    expect($correo->getHtmlBody())->toContain('Viajero enfermo')
        ->and(adjuntosDe($correo))->toBe([]);
});

it('retries a failed send with growing delays until it gives up', function () {
    servidorDeCorreoCaido();
    $this->freezeSecond();
    $reserva = Reserva::factory()->confirmada()->create(['correo_contacto' => 'ana@example.com']);

    $this->withoutDefer();
    app(DespacharAvisos::class)->boletos($reserva);
    $envio = NotificacionEnviada::sole();

    expect($envio->estado)->toBe(NotificacionEnviada::PENDIENTE)
        ->and($envio->intentos)->toBe(1)
        ->and($envio->ultimo_error)->toContain('no responde')
        ->and($envio->proximo_intento_en->equalTo(now()->addMinutes(2)))->toBeTrue();

    // Antes de su turno no se reintenta.
    $this->artisan('avisos:reintentar')->assertSuccessful();
    expect($envio->refresh()->intentos)->toBe(1);

    foreach (range(2, 6) as $intento) {
        $this->travel(1)->days();
        $this->artisan('avisos:reintentar')->assertSuccessful();
    }

    expect($envio->refresh()->estado)->toBe(NotificacionEnviada::FALLIDO)
        ->and($envio->intentos)->toBe(6)
        ->and($envio->proximo_intento_en)->toBeNull();
});

it('delivers a pending send on a later retry', function () {
    servidorDeCorreoCaido();
    $reserva = Reserva::factory()->confirmada()->create(['correo_contacto' => 'ana@example.com']);
    $this->withoutDefer();
    app(DespacharAvisos::class)->boletos($reserva);

    config(['mail.default' => 'array']);
    $this->travel(5)->minutes();
    $this->artisan('avisos:reintentar')->assertSuccessful();

    expect(NotificacionEnviada::sole()->only(['estado', 'intentos', 'ultimo_error']))->toEqual([
        'estado' => NotificacionEnviada::ENVIADO,
        'intentos' => 2,
        'ultimo_error' => null,
    ]);
});

it('has nothing to send when a sale left no email address', function () {
    $reserva = Reserva::factory()->confirmada()->create(['id_usuario' => null, 'correo_contacto' => null]);

    app(DespacharAvisos::class)->boletos($reserva);

    expect(NotificacionEnviada::count())->toBe(0);
});

it('lets whoever sends notifications audit the log and resend what failed', function () {
    $reserva = Reserva::factory()->confirmada()->create();
    $envio = NotificacionEnviada::create([
        'tipo' => 'Boleto',
        'destinatario' => 'ana@example.com',
        'asunto' => 'Tus boletos',
        'id_reserva' => $reserva->id_reserva,
        'estado' => NotificacionEnviada::FALLIDO,
        'intentos' => 6,
    ]);

    $this->actingAs(Usuario::factory()->conPermisos(['boletos.ver'])->create());
    $this->get(route('avisos.index'))->assertForbidden();
    $this->post(route('avisos.reenviar', $envio))->assertForbidden();

    $this->actingAs(Usuario::factory()->conPermisos(['notificaciones.enviar'])->create());
    $this->get(route('avisos.index', ['estado' => 'Fallido']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('avisos/Index')
            ->has('envios', 1)
            ->where('resumen.Fallido', 1)
            ->where('envios.0.reserva.codigo_reserva', $reserva->codigo_reserva));

    $this->postJson(route('avisos.reenviar', $envio))->assertOk()->assertJsonPath('estado', NotificacionEnviada::ENVIADO);
    $this->postJson(route('avisos.reenviar', $envio))->assertStatus(409);
});
