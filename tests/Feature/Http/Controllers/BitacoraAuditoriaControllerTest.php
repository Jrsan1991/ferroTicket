<?php

use App\Models\BitacoraAuditoria;
use App\Models\Usuario;
use Inertia\Testing\AssertableInertia;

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

describe('inertia views', function () {
    it('renders bitacora/Index paginated with filter options', function () {
        BitacoraAuditoria::factory()->create(['entidad' => 'Viaje']);
        BitacoraAuditoria::factory()->create(['entidad' => 'Tarifa']);

        $this->actingAs(Usuario::factory()->conPermisos(['bitacora.ver'])->create())
            ->get(route('bitacora.index', ['entidad' => 'Tarifa']))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('bitacora/Index')
                ->has('registros.data', 1)
                ->where('registros.data.0.entidad', 'Tarifa')
                ->where('filtros.entidad', 'Tarifa')
                ->where('entidades', ['Tarifa', 'Viaje'])
                ->has('usuarios', 2));
    });

    it('renders bitacora/Show with the audited values', function () {
        $registro = BitacoraAuditoria::factory()->create();

        $this->actingAs(Usuario::factory()->conPermisos(['bitacora.ver'])->create())
            ->get(route('bitacora.show', $registro))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('bitacora/Show')
                ->where('registro.id_bitacora', $registro->id_bitacora)
                ->where('registro.valores_nuevos.estado_viaje', 'Programado'));
    });

    it('returns 403 for the browser page without bitacora.ver', function () {
        $this->actingAs(Usuario::factory()->create())
            ->get(route('bitacora.index'))
            ->assertForbidden();
    });
});
