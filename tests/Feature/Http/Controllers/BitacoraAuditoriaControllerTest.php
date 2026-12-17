<?php

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;

it('returns 401 when a guest requests the audit log', function () {
    $this->getJson(route('bitacora.index'))->assertUnauthorized();
});

describe('index', function () {
    it('lists the audit log filtered by entity', function () {
        $reserva = BitacoraAuditoria::factory()->create(['entidad' => 'Reserva']);
        BitacoraAuditoria::factory()->create(['entidad' => 'Pago']);

        $this->actingAs(Usuario::factory()->conPermisos(['bitacora.ver'])->create())
            ->getJson(route('bitacora.index', ['entidad' => 'Reserva']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_bitacora', $reserva->id_bitacora);
    });

    it('returns 403 without the bitacora.ver permission', function () {
        $this->actingAs(Usuario::factory()->create())
            ->getJson(route('bitacora.index'))
            ->assertForbidden();
    });
});

describe('show', function () {
    it('shows the audit log entry', function () {
        $registro = BitacoraAuditoria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['bitacora.ver'])->create())
            ->getJson(route('bitacora.show', $registro))
            ->assertOk()
            ->assertJsonPath('id_bitacora', $registro->id_bitacora);
    });
});
