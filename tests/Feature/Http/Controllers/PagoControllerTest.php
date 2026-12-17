<?php

use App\Models\Boleto;
use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Usuario;

it('returns 401 when a guest requests the payments', function () {
    $this->getJson(route('pagos.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists only the payments of the user reservations without pagos.ver', function () {
        $usuario = Usuario::factory()->create();
        $propio = Pago::factory()->for(Reserva::factory()->for($usuario, 'usuario'))->create();
        Pago::factory()->create();

        $this->actingAs($usuario)
            ->getJson(route('pagos.index'))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id_pago', $propio->id_pago);
    });
});

describe('store', function () {
    it('confirms the reservation and issues its tickets when the payment covers the total', function () {
        $reserva = Reserva::factory()->create(['monto_total' => 30]);
        $boleto = Boleto::factory()->for($reserva)->pendiente()->create();
        $cajero = Usuario::factory()->conPermisos(['pagos.registrar'])->create();

        $this->actingAs($cajero)
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 30, 'metodo_pago' => 'Efectivo'])
            ->assertCreated()
            ->assertJsonPath('estado_pago', 'Aprobado')
            ->assertJsonPath('id_usuario', $cajero->id_usuario);

        expect($reserva->fresh()->estado_reserva)->toBe('Confirmada')
            ->and($boleto->fresh()->estado_boleto)->toBe('Emitido')
            ->and($reserva->usuario->notificaciones()->sole()->titulo)->toBe('Reserva confirmada');
    });

    it('keeps the reservation pending after a partial payment', function () {
        $reserva = Reserva::factory()->create(['monto_total' => 30]);

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 10, 'metodo_pago' => 'Tarjeta'])
            ->assertCreated();

        expect($reserva->fresh()->estado_reserva)->toBe('Pendiente');
    });

    it('does not confirm the reservation when the payment is registered as pending', function () {
        $reserva = Reserva::factory()->create(['monto_total' => 30]);

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), [
                'id_reserva' => $reserva->id_reserva, 'monto' => 30, 'metodo_pago' => 'Transferencia', 'estado_pago' => 'Pendiente',
            ])
            ->assertCreated()
            ->assertJsonPath('estado_pago', 'Pendiente');

        expect($reserva->fresh()->estado_reserva)->toBe('Pendiente');
    });

    it('returns 422 when the amount exceeds the outstanding balance', function () {
        $reserva = Reserva::factory()->create(['monto_total' => 30]);
        Pago::factory()->for($reserva)->create(['monto' => 20]);

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 15, 'metodo_pago' => 'Efectivo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['monto' => 'El monto supera el saldo pendiente de 10.00.']);
    });

    it('returns 422 when the reservation has expired', function () {
        $reserva = Reserva::factory()->expirada()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 1, 'metodo_pago' => 'Efectivo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_reserva' => 'La reserva ha expirado.']);
    });

    it('returns 422 when the reservation is not pending', function () {
        $reserva = Reserva::factory()->cancelada()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 1, 'metodo_pago' => 'Efectivo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_reserva' => 'La reserva no está pendiente de pago.']);
    });

    it('returns 422 when required fields are missing', function () {
        $this->actingAs(Usuario::factory()->conPermisos(['pagos.registrar'])->create())
            ->postJson(route('pagos.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id_reserva', 'monto', 'metodo_pago']);
    });

    it('returns 403 without the pagos.registrar permission', function () {
        $reserva = Reserva::factory()->create();

        $this->actingAs($reserva->usuario)
            ->postJson(route('pagos.store'), ['id_reserva' => $reserva->id_reserva, 'monto' => 1, 'metodo_pago' => 'Efectivo'])
            ->assertForbidden();
    });
});

describe('update', function () {
    it('approves a pending payment and confirms the fully paid reservation', function () {
        $reserva = Reserva::factory()->create(['monto_total' => 30]);
        $pago = Pago::factory()->for($reserva)->pendiente()->create(['monto' => 30]);

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar'])->create())
            ->patchJson(route('pagos.update', $pago), ['estado_pago' => 'Aprobado'])
            ->assertOk()
            ->assertJsonPath('estado_pago', 'Aprobado');

        expect($reserva->fresh()->estado_reserva)->toBe('Confirmada');
    });

    it('rejects a pending payment', function () {
        $pago = Pago::factory()->pendiente()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar'])->create())
            ->patchJson(route('pagos.update', $pago), ['estado_pago' => 'Rechazado'])
            ->assertOk();

        expect($pago->fresh()->estado_pago)->toBe('Rechazado')
            ->and($pago->reserva->fresh()->estado_reserva)->toBe('Pendiente');
    });

    it('returns 409 when the payment is not pending', function () {
        $pago = Pago::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['pagos.editar'])->create())
            ->patchJson(route('pagos.update', $pago), ['estado_pago' => 'Rechazado'])
            ->assertConflict()
            ->assertJsonPath('mensaje', 'Solo se pueden modificar pagos pendientes');
    });

    it('returns 403 without the pagos.editar permission', function () {
        $pago = Pago::factory()->pendiente()->create();

        $this->actingAs(Usuario::factory()->create())
            ->patchJson(route('pagos.update', $pago), ['estado_pago' => 'Aprobado'])
            ->assertForbidden();
    });
});
